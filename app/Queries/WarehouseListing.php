<?php

namespace App\Queries;

use App\Support\ListingSort;

use App\Services\WarehouseStockAvailability;
use App\Models\Warehouse;
use App\Support\ListingText;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseListing
{
    public const SORTS = ['warehouse_name' => 'Raktár neve', 'location' => 'Cím', 'products_count' => 'Készleten lévő termékfajták', 'total_quantity' => 'Összkészlet'];
    public array $filters;

    public function __construct(Request $request)
    {
        if (filter_var($request->input('warehouse_id'), FILTER_VALIDATE_INT) !== false) \App\Support\BusinessReadAccess::current()?->assertWarehouse((int)$request->input('warehouse_id'));
        $data = $request->validate([
            'search' => 'nullable|string|max:200',
            'warehouse_id' => 'nullable|integer|exists:warehouses,warehouse_id',
            'stock' => 'nullable|in:stocked,empty',
            ...ListingSort::rules(self::SORTS),
            'per_page' => ['nullable', 'integer', Rule::in([15,25,50,100])],
            'page' => 'nullable|integer|min:1',
        ]);
        $this->filters = ListingSort::normalize([
            'search' => trim($data['search'] ?? ''), 'stock' => $data['stock'] ?? '',
            'warehouse_id' => $data['warehouse_id'] ?? '',
            'per_page' => (int) ($data['per_page'] ?? 15),
        ] + array_intersect_key($data, array_flip(['sort_by', 'sort_dir', 'then_by', 'then_dir'])), self::SORTS, 'warehouse_name', 'asc');
    }

    public function query(bool $suggestions = false)
    {
        $query = $suggestions ? Warehouse::query() : Warehouse::withUsage()
            ->leftJoinSub(InventoryMetrics::totals(InventoryMetrics::stockRows(), ['warehouse_id']), 'warehouse_metrics', 'warehouse_metrics.warehouse_id', '=', 'warehouses.warehouse_id')
            ->withCount(['stocks as products_count' => fn($stock) => $stock->where('quantity', '>', 0)])
            ->selectRaw('(SELECT COALESCE(SUM(quantity), 0) FROM stocks WHERE stocks.warehouse_id = warehouses.warehouse_id) as total_quantity')
            ->selectRaw('(SELECT COALESCE(SUM(quarantined_quantity), 0) FROM stocks WHERE stocks.warehouse_id = warehouses.warehouse_id) as total_quarantined')
            ->selectRaw('CASE WHEN warehouse_metrics.rows_count IS NULL THEN 0 ELSE warehouse_metrics.available END AS total_available');
        \App\Support\BusinessReadAccess::current()?->local($query, 'warehouses.warehouse_id');
        if ($this->filters['warehouse_id'] !== '') $query->whereKey($this->filters['warehouse_id']);
        foreach (preg_split('/\s+/u', $this->filters['search'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn ($q) => ListingText::contains(ListingText::contains($q, 'warehouse_name', $word), 'location', $word, 'or'));
        }
        if ($this->filters['stock'] === 'stocked') $query->whereHas('stocks', fn($q) => $q->where('quantity', '>', 0));
        if ($this->filters['stock'] === 'empty') $query->whereDoesntHave('stocks', fn($q) => $q->where('quantity', '>', 0));
        if ($suggestions) return $query->orderBy('warehouse_name')->orderBy('warehouse_id');
        foreach (ListingSort::levels($this->filters, self::SORTS, 'warehouse_name', 'asc') as ['field' => $field, 'direction' => $direction]) {
            if ($field === 'location') $query->orderByRaw("CASE WHEN location IS NULL OR TRIM(location) = '' THEN 1 ELSE 0 END");
            $query->orderBy($field, $direction);
        }

        return $query->orderBy('warehouses.warehouse_id');
    }
}
