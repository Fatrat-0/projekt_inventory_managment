<?php

namespace App\Queries;

use App\Support\ListingSort;

use App\Models\{InventoryMovement, Partner, Product, Warehouse, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class MovementListing
{
    public const SORTS = ['created_at' => 'Dátum', 'type' => 'Irány', 'product_name' => 'Termék',
        'warehouse_name' => 'Raktár', 'quantity' => 'Mennyiség', 'user_name' => 'Rögzítette'];
    public const KINDS = [
        'regular' => 'Kézi és fuvaros mozgások',
        'return' => 'Visszáruk',
        'quarantined' => 'Minősítésre váró visszáruk',
        'scrap' => 'Selejtezések',
    ];

    public array $filters;
    private ?\App\Support\StockAnalysisScope $analysisScope=null;

    public function __construct(private Request $request)
    {
        $access = \App\Support\BusinessReadAccess::current();
        $access?->requireLocal();
        if (filter_var($request->input('warehouse_id'), FILTER_VALIDATE_INT) !== false) $access?->assertWarehouse((int)$request->input('warehouse_id'));
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'partner_analysis'=>'nullable|in:1', 'category_id'=>'nullable|integer|exists:categories,category_id',
            'type' => ['nullable', Rule::in(['in', 'out', 'all'])],
            'kind' => ['nullable', Rule::in(['all', 'regular', 'return', 'scrap', 'quarantined'])],
            'origin' => ['nullable', Rule::in(array_keys(InventoryMovement::ORIGIN_LABELS))],
            'product_id' => ['nullable', 'integer', 'exists:products,product_id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,warehouse_id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => array_merge(['nullable', 'date_format:Y-m-d'], $request->filled('date_from') ? ['after_or_equal:date_from'] : []),
            ...ListingSort::rules(self::SORTS),
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $this->filters = array_replace(array_fill_keys(['search', 'type', 'kind', 'origin', 'product_id', 'warehouse_id', 'user_id', 'partner_id', 'date_from', 'date_to'], null), $data);
        if (isset($data['partner_analysis'])) $this->filters['partner_analysis']=(string)$data['partner_analysis'];
        $this->filters['search'] = trim($data['search'] ?? '');
        $this->filters['type'] = ($data['type'] ?? null) === 'all' ? null : ($data['type'] ?? null);
        $this->filters['kind'] = ($data['kind'] ?? null) === 'all' ? null : ($data['kind'] ?? null);
        $this->filters = ListingSort::normalize($this->filters, self::SORTS, 'created_at', 'desc');
        $this->filters['per_page'] = (int) ($data['per_page'] ?? 10);
        unset($this->filters['page']);
        if (($this->filters['partner_analysis']??null)==='1') $this->analysisScope=new \App\Support\StockAnalysisScope($this->request,$this->request->user());
    }

    public function query(): Builder
    {
        $f = $this->filters;
        $query = InventoryMovement::with(['product', 'warehouse', 'user', 'partner', 'qualityAction']);
        \App\Support\BusinessReadAccess::current()?->local($query, 'inventory_movements.warehouse_id');
        if (($f['partner_analysis']??null)==='1') {
            $scope=$this->analysisScope;
            $query->whereIn('inventory_movements.warehouse_id',$scope->selectedWarehouseIds())->whereRaw('('.\App\Support\MovementFlow::sql('inventory_movements').') IN (?, ?, ?, ?)',array_keys(\App\Queries\PartnerAnalytics::FLOWS));
            if ($scope->categoryIds!==null) $query->whereHas('product',fn($p)=>$p->whereIn('category_id',$scope->categoryIds));
        }
        match ($f['origin']) {
            'manual_in', 'manual_out' => $query->whereNull('inventory_movements.return_of_id')->whereNull('inventory_movements.scrap_of_id')
                ->whereNull('inventory_movements.shipment_transit_item_id')->whereNull('inventory_movements.shipment_receipt_item_id')
                ->where('inventory_movements.type', $f['origin'] === 'manual_in' ? 'in' : 'out'),
            'shipment_dispatch' => $query->whereNotNull('inventory_movements.shipment_transit_item_id'),
            'shipment_receipt' => $query->whereNotNull('inventory_movements.shipment_receipt_item_id'),
            'return' => $query->whereNotNull('inventory_movements.return_of_id'),
            'scrap' => $query->whereNotNull('inventory_movements.scrap_of_id'),
            default => null,
        };
        if ($f['kind'] === 'regular') $query->whereNull('inventory_movements.return_of_id')->whereNull('inventory_movements.scrap_of_id');
        if ($f['kind'] === 'return') $query->whereNotNull('inventory_movements.return_of_id');
        if ($f['kind'] === 'scrap') $query->whereNotNull('inventory_movements.scrap_of_id');
        if ($f['kind'] === 'quarantined') $query->whereNotNull('inventory_movements.return_of_id')->where('type', 'in')
            ->whereRaw('inventory_movements.quarantined_quantity > (SELECT COALESCE(SUM(return_quality_actions.quantity), 0) FROM return_quality_actions WHERE return_quality_actions.return_movement_id = inventory_movements.id)');
        foreach (['type', 'product_id', 'warehouse_id', 'user_id', 'partner_id'] as $key) {
            if ($f[$key] !== null && $f[$key] !== '') {
                if ($key==='partner_id' && ($f['partner_analysis']??null)==='1') $query->whereRaw(\App\Support\MovementFlow::partnerSql('inventory_movements').' = ?',[(int)$f[$key]]);
                else $query->where('inventory_movements.'.$key, $f[$key]);
            }
        }
        foreach (preg_split('/\s+/u', $f['search'], -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $token).'%';
            $movementId = null;
            if (preg_match('/^MOZ-([0-9]+)$/i', $token, $matches)) {
                $digits = ltrim($matches[1], '0');
                $max = (string) PHP_INT_MAX;
                if ($digits !== '' && (strlen($digits) < strlen($max)
                    || (strlen($digits) === strlen($max) && strcmp($digits, $max) <= 0))) {
                    $movementId = (int) $digits;
                }
            }
            $query->where(function (Builder $q) use ($pattern, $movementId) {
                $q->whereRaw("reference LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("return_reason LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('qualityAction', fn (Builder $a) => $a->whereRaw("reason LIKE ? ESCAPE '!'", [$pattern]))
                    ->orWhereRaw("partner_name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('partner', fn (Builder $p) => $p->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]))
                    ->orWhereHas('product', fn (Builder $p) => $p->where(function (Builder $p) use ($pattern) {
                        $p->whereRaw("product_name LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("sku LIKE ? ESCAPE '!'", [$pattern]);
                    }));
                if ($movementId !== null) $q->orWhere('inventory_movements.id', $movementId);
            });
        }
        if ($f['date_from']) $query->where('inventory_movements.created_at', '>=', Carbon::createFromFormat('!Y-m-d', $f['date_from'], ($f['partner_analysis']??null)==='1'?'Europe/Budapest':'UTC')->utc());
        if ($f['date_to']) $query->where('inventory_movements.created_at', '<', Carbon::createFromFormat('!Y-m-d', $f['date_to'], ($f['partner_analysis']??null)==='1'?'Europe/Budapest':'UTC')->addDay()->utc());
        foreach (ListingSort::levels($this->filters, self::SORTS, 'created_at', 'desc') as ['field' => $field, 'direction' => $direction]) {
            $related = match ($field) {
                'product_name' => Product::select('product_name')->whereColumn('products.product_id', 'inventory_movements.product_id'),
                'warehouse_name' => Warehouse::select('warehouse_name')->whereColumn('warehouses.warehouse_id', 'inventory_movements.warehouse_id'),
                'user_name' => User::select('name')->whereColumn('users.id', 'inventory_movements.user_id'),
                default => null,
            };
            $query->orderBy($related ?? 'inventory_movements.'.$field, $direction);
        }

        return $query->orderBy('inventory_movements.id', $this->filters['sort_dir']);
    }

    public function datePresets(): array
    {
        $today = Carbon::today();
        $ranges = [
            'today' => ['Ma', $today, $today],
            'last7' => ['Elmúlt 7 nap', $today->copy()->subDays(6), $today],
            'last30' => ['Elmúlt 30 nap', $today->copy()->subDays(29), $today],
            'month' => ['Ez a hónap', $today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
        ];
        $presets = [];
        foreach ($ranges as $key => [$label, $from, $to]) {
            $from = $from->toDateString();
            $to = $to->toDateString();
            $presets[$key] = [
                'label' => $label,
                'from' => $from, 'to' => $to,
                'url' => route('movements.index', array_replace($this->filters, ['date_from' => $from, 'date_to' => $to])),
                'active' => $this->filters['date_from'] === $from && $this->filters['date_to'] === $to,
            ];
        }
        return $presets;
    }

    public function labels(): array
    {
        $f = $this->filters;
        $labels = [];
        if ($f['search'] !== '') $labels['search'] = 'Keresés: '.$f['search'];
        if ($f['type']) $labels['type'] = $f['type'] === 'in' ? 'Bevételezés' : 'Kiadás';
        if ($f['kind']) $labels['kind'] = self::KINDS[$f['kind']];
        if ($f['origin']) $labels['origin'] = InventoryMovement::ORIGIN_LABELS[$f['origin']];
        if ($f['product_id']) $labels['product_id'] = 'Termék: '.Product::findOrFail($f['product_id'])->product_name;
        if ($f['warehouse_id']) $labels['warehouse_id'] = 'Raktár: '.Warehouse::findOrFail($f['warehouse_id'])->warehouse_name;
        if ($f['user_id']) $labels['user_id'] = 'Rögzítette: '.User::findOrFail($f['user_id'])->name;
        if ($f['partner_id']) {
            $partner = Partner::findOrFail($f['partner_id']);
            $labels['partner_id'] = 'Partner: '.$partner->name.($partner->isArchived() ? ' (Archivált)' : '');
        }
        if ($this->analysisScope && $this->analysisScope->filters['category_id']!==null) $labels['category_id']='Kategóriaág: '.$this->analysisScope->categories->get($this->analysisScope->filters['category_id'])?->category_name;
        if ($f['date_from']) $labels['date_from'] = 'Ettől: '.$f['date_from'];
        if ($f['date_to']) $labels['date_to'] = 'Eddig: '.$f['date_to'];
        return $labels;
    }
}
