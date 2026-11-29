<?php

namespace App\Http\Controllers;

use App\Models\{Warehouse, WarehouseLocation, WarehousePlacement, WarehouseStorageSystem};
use App\Policies\WarehouseRelocationPolicy;
use App\Services\{TransferWorkflowOperations, WarehouseCapacity, WarehouseLoadVerificationService};
use App\Support\{ListingReturnContext, ListingSort, ListingSuggestions, ListingText, WarehouseListContext, WarehouseStockContext, WarehouseStorageOverview};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WarehouseLocationController extends Controller
{
    public const SORTS = ['code' => 'Azonosító', 'name' => 'Megnevezés', 'kind' => 'Típus'];

    public function index(Request $request, Warehouse $warehouse)
    {
        $filters = ListingSort::normalize($request->validate([
            'search' => 'nullable|string|max:100',
            'group' => 'nullable|in:systems,unassigned',
            'per_page' => 'nullable|integer|in:15,24,25,50,100',
            'system_page' => 'nullable|integer|min:1|max:2147483647',
            'location_page' => 'nullable|integer|min:1|max:2147483647',
            ...ListingSort::rules(self::SORTS),
        ]), self::SORTS, 'code', 'asc');
        $systemsQuery = $warehouse->storageSystems()->with(['zone', 'levels'])->withCount('locations');
        $locationsQuery = $warehouse->storageLocations()->whereNull('system_id')->withCapacityUsage();
        foreach (preg_split('/\s+/u', trim($filters['search'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            foreach ([$systemsQuery, $locationsQuery] as $query) {
                $model = $query->getRelated();
                $query->where(function ($match) use ($model, $word) {
                    ListingText::contains(ListingText::contains($match, $model->qualifyColumn('code'), $word),
                        $model->qualifyColumn('name'), $word, 'or');
                    if ($model instanceof WarehouseStorageSystem && preg_match('/^T([1-9][0-9]{0,18})$/iD', $word, $legacy)) {
                        $match->orWhere(fn ($old) => $old->whereNull($model->qualifyColumn('code'))->where($model->qualifyColumn('id'), $legacy[1]));
                    }
                });
            }
        }
        if (($filters['group'] ?? null) === 'systems') $locationsQuery->whereRaw('1 = 0');
        if (($filters['group'] ?? null) === 'unassigned') $systemsQuery->whereRaw('1 = 0');
        foreach (ListingSort::levels($filters, self::SORTS, 'code', 'asc') as ['field' => $field, 'direction' => $direction]) {
            if ($field === 'code') $systemsQuery->orderByRaw('warehouse_storage_systems.code IS NULL');
            $systemsQuery->orderBy('warehouse_storage_systems.'.$field, $direction);
            $locationsQuery->orderBy('warehouse_locations.'.$field, $direction);
        }
        $systemsQuery->orderBy('warehouse_storage_systems.id');
        $locationsQuery->orderBy('warehouse_locations.id');

        if (ListingSuggestions::requested($request)) {
            if (!ListingSuggestions::hasQuery($filters)) return ListingSuggestions::response();
            $rows = $systemsQuery->limit(9)->get()->concat($locationsQuery->limit(9)->get());

            return ListingSuggestions::response($rows, function (WarehouseStorageSystem|WarehouseLocation $row) {
                $code = $row instanceof WarehouseStorageSystem ? $row->displayCode() : $row->code;

                return ['key' => $row->getTable().'-'.$row->id, 'value' => $code, 'name' => $row->name, 'detail' => $code];
            });
        }

        $size = $filters['per_page'] ?? 24;
        $systems = $systemsQuery->paginate($size, pageName: 'system_page')->withQueryString();
        $summaries = WarehouseStorageOverview::systemSummaries($systems->getCollection());
        $locations = $locationsQuery->paginate($size, pageName: 'location_page')->withQueryString();
        $availability = WarehouseStorageOverview::locationAvailability($locations->getCollection());
        $storageContext = ListingReturnContext::encode('warehouses.locations.index',
            ['warehouse' => (int) $warehouse->getKey()] + $filters);
        $products = $locations->isEmpty() ? collect() : WarehouseStorageOverview::products($warehouse->getKey(), locationIds: $locations->getCollection()->modelKeys());
        $unassignedIncoming = $warehouse->incomingTransfers()->where('status', 'pending')->whereNull('to_location_id')->count();

        return view('warehouses.locations.index', $this->viewData($request, $warehouse)
            + compact('locations', 'systems', 'summaries', 'products', 'unassignedIncoming', 'filters', 'availability', 'storageContext'));
    }

    public function show(
        Request $request, Warehouse $warehouse, WarehouseLocation $warehouseLocation, WarehouseRelocationPolicy $access, WarehouseLoadVerificationService $checks,
    ) {
        $location = $warehouse->storageLocations()->with(['system.zone', 'level'])->withCapacityUsage()->findOrFail($warehouseLocation->id);
        $capacity = WarehouseStorageOverview::locationAvailability($location->newCollection([$location]))[$location->id];
        $sharedFreeWeight = $location->system_id === null ? [] : [$location->id => $capacity['weight']];
        $placements = $location->placements()->with('stock.product')->latest('id')->paginate(20)->withQueryString();
        $allowed = $location->system_id === null ? collect() : $location->allowedCategories()->pluck('categories.category_id');
        $stocks = $warehouse->stocks()->with('product')->withPendingPutaway()->withSum('placements as assigned_quantity', 'quantity')
            ->selectSub(\App\Services\WarehouseStockAvailability::stagedTasks()
                ->whereColumn('warehouse_transfer_tasks.stock_id', 'stocks.id')
                ->selectRaw('COALESCE(SUM(staged_quantity), 0)'), 'staged_quantity')
            ->when($allowed->isNotEmpty(), fn ($query) => $query->whereHas('product', fn ($products) => $products->whereIn('category_id', $allowed)))
            ->whereColumn('quantity', '>', 'quarantined_quantity')->get()
            ->filter(fn ($stock) => $stock->available_quantity > $stock->assigned_quantity + $stock->staged_quantity)
            ->sortBy('product.product_name');

        $canHandleStock = $access->canAccessWarehouse($request->user(), (int) $warehouse->getKey());
        $loadChecks = $canHandleStock
            ? $checks->counts($request->user(), $warehouse, $location->id) : null;

        return view('warehouses.locations.show', $this->viewData($request, $warehouse)
            + compact('location', 'placements', 'stocks', 'capacity', 'sharedFreeWeight', 'loadChecks', 'canHandleStock'));
    }

    public function store(Request $request, Warehouse $warehouse, WarehouseCapacity $capacity)
    {
        $location = $capacity->saveLocation($warehouse, $this->locationData($request));

        return $this->backToLocation($request, $warehouse, $location, 'A tárhely létrejött.');
    }

    public function update(Request $request, Warehouse $warehouse, WarehouseLocation $warehouseLocation, WarehouseCapacity $capacity)
    {
        $location = $warehouse->storageLocations()->findOrFail($warehouseLocation->id);
        $capacity->saveLocation($warehouse, $this->locationData($request, true), $location);

        return $this->backToLocation($request, $warehouse, $location, 'A tárhely adatai frissültek.');
    }

    public function place(Request $request, Warehouse $warehouse, WarehouseLocation $warehouseLocation, WarehouseCapacity $capacity)
    {
        $location = $warehouse->storageLocations()->findOrFail($warehouseLocation->id);
        $data = $request->validate([
            'request_key' => 'required|uuid',
            'product_id' => 'required|integer|exists:products,product_id',
            'quantity' => 'required|integer|min:1|max:2147483647',
            'cargo_weight_kg' => 'required|'.WarehouseCapacity::WEIGHT_RULE,
            'pallet_slots' => 'nullable|'.WarehouseCapacity::SLOT_RULE,
        ], [], ['cargo_weight_kg' => 'teljes tömeg', 'pallet_slots' => 'raklapok száma']);
        DB::transaction(function () use ($request, $capacity, $warehouse, $location, $data) {
            $actor = app(TransferWorkflowOperations::class)->currentActor($request->user());
            app(WarehouseRelocationPolicy::class)->authorize($actor, (int) $warehouse->getKey(), locked: true);
            $capacity->place($location, $data + ['user_id' => $actor->id]);
        }, 3);

        return $this->backToLocation($request, $warehouse, $location, 'A készlet a tárhelyhez rendelve.');
    }

    public function release(Request $request, Warehouse $warehouse, WarehouseLocation $warehouseLocation, WarehousePlacement $placement, WarehouseCapacity $capacity)
    {
        $location = $warehouse->storageLocations()->findOrFail($warehouseLocation->id);
        abort_unless((int) $placement->warehouse_location_id === $location->id, 404);
        DB::transaction(function () use ($request, $capacity, $warehouse, $location, $placement) {
            $actor = app(TransferWorkflowOperations::class)->currentActor($request->user());
            app(WarehouseRelocationPolicy::class)->authorize($actor, (int) $warehouse->getKey(), locked: true);
            $capacity->release($location, $placement);
        }, 3);

        return $this->backToLocation($request, $warehouse, $location, 'A tétel kikerült a tárhelyről. A raktári foglalások érvényben maradnak.');
    }

    private function locationData(Request $request, bool $editing = false): array
    {
        if (is_string($request->input('code'))) $request->merge(['code' => Str::upper(trim($request->input('code')))]);
        $rules = [
            'code' => ['required', 'string', 'max:32', 'regex:/\A[A-Z0-9][A-Z0-9._-]*\z/'],
            'name' => 'required|string|max:100',
            'kind' => 'required|in:shelf,pallet',
            'max_weight_kg' => 'required|'.WarehouseCapacity::WEIGHT_RULE,
            'max_pallet_slots' => 'exclude_unless:kind,pallet|required|'.WarehouseCapacity::SLOT_RULE,
        ];
        if ($editing) $rules += ['active' => 'required|boolean', 'lock_version' => 'required|integer|min:1'];

        return $request->validate($rules, ['code.regex' => 'A kódban betű, szám, pont, kötőjel és aláhúzás szerepelhet.'], [
            'code' => 'tárhelykód', 'name' => 'megnevezés', 'kind' => 'tárhely típusa',
            'max_weight_kg' => 'maximális terhelés', 'max_pallet_slots' => 'raklapférőhely',
        ]);
    }

    private function context(Request $request): array
    {
        return array_filter([
            'context' => WarehouseListContext::token($request->query('context')),
            'detail_context' => WarehouseStockContext::token($request->query('detail_context')),
            'storage_context' => ListingReturnContext::token($request->query('storage_context')),
        ], fn ($value) => $value !== '');
    }

    private function viewData(Request $request, Warehouse $warehouse): array
    {
        $canManage = in_array($request->user()->role, ['admin', 'manager'], true);
        $context = $this->context($request);
        return compact('warehouse', 'canManage') + ['params' => ['warehouse' => $warehouse] + $context];
    }

    private function backToLocation(Request $request, Warehouse $warehouse, WarehouseLocation $location, string $message)
    {
        return redirect()->route('warehouses.locations.show', ['warehouse' => $warehouse, 'warehouseLocation' => $location] + $this->context($request))
            ->with('success', $message);
    }
}
