<?php

namespace App\Support;

use App\Models\{Category, Product, User, Warehouse};
use App\Queries\InventoryMetrics;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

/** Scope of the new analyses only; the established shared stock list is unchanged. */
class StockAnalysisScope
{
    private ?array $receiptIds = null;
    public BusinessReadAccess $read;
    public string $mode;
    public array $filters;
    public array $warehouseIds;
    public \Illuminate\Support\Collection $warehouses;
    public \Illuminate\Support\Collection $categories;
    public ?array $categoryIds;

    public function __construct(public Request $request, public User $actor)
    {
        $cached = $request === request() ? BusinessReadAccess::current() : null;
        $this->read = $cached && $cached->actor->is($actor) ? $cached : BusinessReadAccess::capture($actor);
        $this->actor = $this->read->actor;
        $actor = $this->actor;
        $partner = $request->routeIs('partners.*','reports.partner-statistics') || $request->boolean('partner_analysis');
        $detailed = $request->routeIs('products.statistics', 'products.abc', 'reports.product-statistics', 'reports.product-abc', 'categories.statistics', 'reports.category');
        abort_if($partner && !$this->read->values(), 403, 'A partnerforgalmi elemzés vezetői nézet.');
        $localIds = $detailed ? $this->read->analysisIds() : $this->read->warehouseIds();
        $defaultMode = !$partner && !$request->filled('warehouse_id') && ($this->read->admin() || ($this->read->values() && !$localIds)) ? 'network' : 'local';
        if ($request->routeIs('stock.shortages','stock.replenishment','reports.stock-shortages','reports.replenishment') && !$request->has('mode') && $localIds) $defaultMode='local';
        if ($this->read->admin() && $request->routeIs('warehouses.statistics','warehouses.statistics-pdf')) $defaultMode='local';
        $mode = $request->input('scope', $request->input('mode') === 'global' ? 'network' : $defaultMode);
        abort_unless(is_string($mode) && in_array($mode, ['local','network'], true), 422, 'Válassz helyi vagy hálózati nézetet.');
        $this->mode = $mode;
        abort_if($this->network() && $request->routeIs('stock.replenishment','reports.replenishment'), 403, 'Az utánpótlás részletei kizárólag helyi raktári nézetben érhetők el.');
        abort_if($this->mode === 'network' && (!$this->read->network() || $partner), 403, 'Ehhez a hálózati összesítéshez nincs jogosultságod.');
        abort_if($this->mode === 'network' && $request->filled('warehouse_id'), 403, 'A hálózati összesítés nem szűkíthető idegen raktári részletekre.');
        $request->attributes->set('business-read-network', $this->network());
        $data = $request->validate([
            'warehouse_id'=>'nullable|integer|min:1', 'category_id'=>'nullable|integer|exists:categories,category_id',
            'product_id'=>'nullable|integer|min:1', 'context'=>'nullable|string|max:8192',
        ], ['warehouse_id.*'=>'Válassz érvényes raktárat.', 'category_id.*'=>'Válassz érvényes kategóriát.', 'product_id.*'=>'Válassz érvényes terméket.', 'context.*'=>'A megőrzött listaállapot nem érvényes.']);
        $query = Warehouse::whereIntegerInRaw('warehouse_id', $localIds)->orderBy('warehouse_name')->orderBy('warehouse_id');
        $this->warehouses = $query->get(['warehouse_id','warehouse_name']);
        $this->warehouseIds = $this->network() ? array_map('intval', Warehouse::pluck('warehouse_id')->all()) : array_map('intval', $this->warehouses->modelKeys());
        abort_unless($this->read->admin() || $this->network() || $this->warehouseIds, 403, 'Ehhez az elemzéshez nincs jogosult raktárad.');
        $this->filters = ['scope'=>$this->mode, 'warehouse_id'=>isset($data['warehouse_id']) ? (int)$data['warehouse_id'] : null,
            'category_id'=>isset($data['category_id']) ? (int)$data['category_id'] : null,
            'product_id'=>isset($data['product_id']) ? (int)$data['product_id'] : null, 'context'=>$data['context'] ?? ''];
        if ($this->filters['warehouse_id'] !== null) abort_unless(in_array($this->filters['warehouse_id'], $this->warehouseIds, true), 404, 'A kért raktári elemzés nem érhető el.');
        $this->categories = Category::orderBy('category_name')->get()->keyBy('category_id');
        $this->categoryIds = $this->filters['category_id'] === null ? null : (new CategoryTree($this->categories))->branchIds($this->filters['category_id']);
        if ($this->filters['product_id'] !== null) abort_unless($this->products(false)->whereKey($this->filters['product_id'])->exists(), 403, 'Ez a termék nem érhető el a készletelemzésben.');
    }

    public function global(): bool { return $this->read->admin() || $this->network(); }
    public function network(): bool { return $this->mode === 'network'; }
    public function values(): bool { return $this->read->values(); }
    public function label(): string { return $this->network() ? 'Teljes raktárhálózat – összesített nézet' : ($this->warehouses->firstWhere('warehouse_id', $this->filters['warehouse_id'])?->warehouse_name ?? 'Saját jogosult raktárak'); }

    public function selectedWarehouseIds(): array { return $this->filters['warehouse_id'] === null ? $this->warehouseIds : [$this->filters['warehouse_id']]; }

    public function products(bool $filtered = true): \Illuminate\Database\Eloquent\Builder
    {
        $query = Product::query();
        if (!$this->global()) $query->whereIn('products.product_id', \Illuminate\Support\Facades\DB::table('stocks')->whereIn('warehouse_id',$this->warehouseIds)->select('product_id'));
        if ($filtered && $this->categoryIds !== null) $query->whereIntegerInRaw('products.category_id',$this->categoryIds);
        return $query;
    }

    public function rows(): Builder
    {
        return InventoryMetrics::stockRows()->whereIn('stock_balances.warehouse_id',$this->selectedWarehouseIds())
            ->join('products as analysis_products','analysis_products.product_id','=','stock_balances.product_id')
            ->addSelect('analysis_products.category_id')->when($this->values(), fn ($q) => $q->addSelect('analysis_products.price'))
            ->when($this->categoryIds !== null, fn ($q)=>$q->whereIntegerInRaw('analysis_products.category_id',$this->categoryIds))
            ->when($this->filters['product_id'] !== null, fn ($q)=>$q->where('stock_balances.product_id',$this->filters['product_id']));
    }

    public function transit(): Builder
    {
        return InventoryMetrics::transitRows()->where(fn ($q)=>$q->whereIn('from_warehouse_id',$this->selectedWarehouseIds())->orWhereIn('to_warehouse_id',$this->selectedWarehouseIds()))
            ->whereIn('product_id',$this->products()->select('products.product_id'))
            ->when($this->filters['product_id'] !== null, fn ($q)=>$q->where('product_id',$this->filters['product_id']));
    }

    public function receiptWarehouseIds(): array
    {
        return $this->receiptIds ??= ($this->global() ? $this->warehouseIds : array_map('intval',$this->actor->warehouseMemberships()->withCapability('receive')->pluck('warehouse_id')->all()));
    }

    public function canInspect(int $warehouseId): bool { return in_array($warehouseId,$this->receiptWarehouseIds(),true); }

    public static function partnerAnalysisAllowed(?User $actor): bool
    {
        if (!$actor) return false;
        $cached=BusinessReadAccess::current();
        $read=$cached && $cached->actor->is($actor)?$cached:BusinessReadAccess::capture($actor);
        return $read->values() && $read->hasLocal();
    }

    public static function navigationAllowed(?User $actor): bool
    {
        if (!$actor) return false;
        $cached=BusinessReadAccess::current();
        $read=$cached && $cached->actor->is($actor)?$cached:BusinessReadAccess::capture($actor);
        return $read->values() || $read->warehouseIds() !== [];
    }
}
