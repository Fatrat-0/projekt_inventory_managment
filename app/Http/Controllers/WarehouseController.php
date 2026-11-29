<?php

namespace App\Http\Controllers;

use App\Http\Requests\WarehouseRequest;
use App\Models\Warehouse;
use App\Policies\WarehouseRelocationPolicy;
use App\Queries\WarehouseListing;
use App\Queries\WarehouseStatistics;
use App\Queries\WarehouseStockListing;
use App\Services\MasterDataEditor;
use App\Services\WarehouseLoadVerificationService;
use App\Services\WarehouseStockAvailability;
use App\Support\WarehouseListContext;
use App\Support\ListingSuggestions;
use App\Support\WarehouseStockContext;
use App\Support\WarehouseStatisticsReport;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

class WarehouseController extends Controller
{
    public function index(Request $request)
    {
        try {
            $listing = new WarehouseListing($request);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect()->route('warehouses.index')->withErrors(['filters' => 'A keresési feltételek egy része már nem érvényes. A szűrőket visszaállítottuk.']);
        }
        $filters = $listing->filters;
        if (ListingSuggestions::requested($request)) {
            if (!ListingSuggestions::hasQuery($filters)) return ListingSuggestions::response();
            return ListingSuggestions::response($listing->query(true)->limit(9)->get(['warehouse_id', 'warehouse_name', 'location']),
                fn ($warehouse) => ['value' => (string) $warehouse->warehouse_id, 'name' => $warehouse->warehouse_name, 'detail' => $warehouse->location ?? '']);
        }
        $warehouses = $listing->query()->paginate($filters['per_page'])->appends($filters);
        if ($request->integer('page', 1) > $warehouses->lastPage()) {
            return redirect()->route('warehouses.index', $filters + ($warehouses->lastPage() > 1 ? ['page' => $warehouses->lastPage()] : []));
        }
        return view('warehouses.index', [
            'warehouses' => $warehouses,
            'filters' => $filters,
            'selectedWarehouse' => $filters['warehouse_id'] !== '' ? Warehouse::find($filters['warehouse_id']) : null,
            'context' => WarehouseListContext::encode($filters + ['page' => $request->integer('page', 1)]),
        ]);
    }

    public function create(Request $request) { return $this->form($request); }
    public function edit(Request $request, Warehouse $warehouse) { return $this->form($request, $warehouse); }

    public function statistics(Request $request)
    {
        $context = WarehouseListContext::token($request->query('context'));
        try {
            $filter = $request->validate(['warehouse_id' => WarehouseStatistics::WAREHOUSE_FILTER]);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect()->route('warehouses.statistics', $context !== '' ? ['context' => $context] : [])
                ->withErrors(['warehouse_id' => 'A kiválasztott raktár nem érhető el. Az összes raktár adatai láthatók.']);
        }

        $warehouseId = isset($filter['warehouse_id']) ? (int) $filter['warehouse_id'] : null;
        $options = Warehouse::orderBy('warehouse_name')->orderBy('warehouse_id')->get(['warehouse_id', 'warehouse_name']);
        $rows = WarehouseStatistics::reportRows($warehouseId);

        $report = new WarehouseStatisticsReport($rows, $warehouseId !== null);

        return view('warehouses.statistics', compact('context', 'warehouseId', 'options', 'rows', 'report'));
    }

    public function show(Request $request, Warehouse $warehouse, WarehouseRelocationPolicy $access, WarehouseLoadVerificationService $checks)
    {
        $context = WarehouseListContext::token($request->query('context', ''));
        try {
            $listing = new WarehouseStockListing($request, $warehouse);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect($this->detailUrl($warehouse, $context))->withErrors(['filters' => 'A készletszűrés egy része már nem érvényes. A szűrőket visszaállítottuk.']);
        }
        $filters = $listing->filters;
        $stocks = $listing->query()->paginate($filters['per_page'])->withQueryString();
        if ($stocks->currentPage() > $stocks->lastPage()) {
            $params = ['warehouse' => $warehouse] + ($context !== '' ? ['context' => $context] : []) + $filters;
            if ($stocks->lastPage() > 1) $params['page'] = $stocks->lastPage();
            return redirect(route('warehouses.show', $params).'#local-stock');
        }
        $available = WarehouseStockAvailability::usableStockSql();
        $stockTotals = $warehouse->stocks()
            ->selectRaw("COALESCE(SUM(quantity), 0) AS quantity, COALESCE(SUM(quarantined_quantity), 0) AS total_quarantined, COALESCE(SUM({$available}), 0) AS total_available, COUNT(CASE WHEN quantity > 0 THEN 1 END) AS products_count")
            ->first();
        $policy = app(\App\Policies\InventoryTransferPolicy::class);
        $incomingQuery = $policy->visibleTo($warehouse->incomingTransfers()->getQuery()->where('status', 'pending'), $request->user());
        $outgoingQuery = $policy->visibleTo($warehouse->outgoingTransfers()->getQuery()->where('status', 'pending'), $request->user());
        $transferTotals = fn($query) => (clone $query)->selectRaw('COUNT(*) AS transfer_count, COALESCE(SUM(quantity), 0) AS quantity')->first();
        $preview = fn($query) => (clone $query)->with(['product', 'fromWarehouse', 'toWarehouse', 'shipmentItem.stop.shipment'])->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get();
        $suggestions = $warehouse->stocks()->with('product')->get();
        $loadChecks = $access->canAccessWarehouse($request->user(), (int) $warehouse->getKey())
            && Schema::hasColumn('warehouse_load_verifications', 'capacity_violation_mask')
            ? $checks->counts($request->user(), $warehouse) : null;

        return view('warehouses.show', [
            'loadChecks' => $loadChecks, 'warehouse' => $warehouse, 'context' => $context, 'returnUrl' => WarehouseListContext::url($context),
            'filters' => $filters, 'stocks' => $stocks,
            'detailContext' => WarehouseStockContext::encode($filters + ['page' => $request->integer('page', 1)]),
            'stockTotals' => $stockTotals, 'incomingTotals' => $transferTotals($incomingQuery), 'outgoingTotals' => $transferTotals($outgoingQuery),
            'incoming' => $preview($incomingQuery), 'outgoing' => $preview($outgoingQuery),
            'movements' => $warehouse->movements()->with(['product', 'user'])->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get(),
            'suggestions' => $suggestions->map(fn($stock) => ['value' => (string)$stock->product_id, 'name' => $stock->product->product_name, 'detail' => $stock->product->sku])->values(),
            'selectedProduct' => $suggestions->firstWhere('product_id', $filters['product_id'])?->product,
        ]);
    }

    public function inventoryPreview(Request $request, Warehouse $warehouse)
    {
        $context = WarehouseListContext::token($request->query('context'));
        $detailContext = WarehouseStockContext::token($request->query('detail_context'));
        try {
            $filters = (new WarehouseStockListing(new Request(WarehouseStockContext::filters($detailContext)), $warehouse))->filters;
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect()->route('warehouses.inventory-preview', ['warehouse' => $warehouse] + ($context !== '' ? ['context' => $context] : []))
                ->withErrors(['filters' => 'A készletszűrés egy része már nem érvényes. A szűrőket visszaállítottuk.']);
        }

        return view('warehouses.pdf-preview', compact('warehouse', 'context', 'detailContext', 'filters'));
    }

    private function form(Request $request, ?Warehouse $warehouse = null)
    {
        $context = WarehouseListContext::token(old('context', $request->query('context', '')));
        $fromDetails = $warehouse && old('from', $request->query('from', '')) === 'details';
        $detailContext = WarehouseStockContext::token(old('detail_context', $request->query('detail_context', '')));
        $returnUrl = $fromDetails ? WarehouseStockContext::url($warehouse, $detailContext, $context) : WarehouseListContext::url($context);
        return view('warehouses.form', compact('warehouse', 'context', 'returnUrl', 'fromDetails', 'detailContext'));
    }

    public function store(WarehouseRequest $request)
    {
        Warehouse::create($request->validated());
        return redirect(WarehouseListContext::url($request->input('context')))->with('success', 'Raktár sikeresen hozzáadva.');
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse)
    {
        $editUrl = route('warehouses.edit', ['warehouse' => $warehouse, 'context' => WarehouseListContext::token($request->input('context')),
            'from' => $request->input('from') === 'details' ? 'details' : '', 'detail_context' => WarehouseStockContext::token($request->input('detail_context'))]);
        MasterDataEditor::update($warehouse, $request, $request->safe()->only(['warehouse_name', 'location']), $editUrl);
        $context = WarehouseListContext::token($request->input('context'));
        $url = $request->input('from') === 'details' ? WarehouseStockContext::url($warehouse, $request->input('detail_context'), $context) : WarehouseListContext::url($context);
        return redirect($url)->with('success', 'Raktár adatai frissítve.');
    }

    public function destroy(Request $request, Warehouse $warehouse)
    {
        $message = 'A raktár nem törölhető, mert készletadat, készletmozgás, átmozgatás, szállítmány vagy tárhely kapcsolódik hozzá. A nulla mennyiségű készletsorok is megőrzendő adatok.';
        try {
            DB::transaction(function () use ($warehouse, $message) {
                $locked = Warehouse::withUsage()->lockForUpdate()->findOrFail($warehouse->warehouse_id);
                if ($locked->is_in_use) throw ValidationException::withMessages(['warehouse' => $message]);
                $locked->delete();
            }, 3);
        } catch (QueryException $e) {
            // A concurrent insert can attach a record after the usage check.
            // The foreign keys remain the final guard and must not become a 500 error.
            if (!in_array($e->errorInfo[0] ?? null, ['23000', '23503'], true)) throw $e;
            throw ValidationException::withMessages(['warehouse' => $message]);
        }
        return redirect(WarehouseListContext::url($request->input('context'), ['warehouse_id', 'page']))->with('success', 'Raktár törölve.');
    }

    private function detailUrl(Warehouse $warehouse, string $context): string
    {
        return route('warehouses.show', ['warehouse' => $warehouse] + ($context !== '' ? ['context' => $context] : []));
    }
}
