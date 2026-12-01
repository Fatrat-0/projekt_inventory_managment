<?php

namespace App\Queries;

use App\Support\StockValue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One grouped read of the existing balance projection, never a second stock ledger. */
class StockDistribution
{
    public static function summary(Collection $rows): array
    {
        return ['physical' => (int) $rows->sum('physical'),
            'available' => $rows->contains(fn ($row) => $row->available === null) ? null : (int) $rows->sum('available'),
            'stock_value' => $rows->reduce(fn ($sum, $row) => StockValue::add($sum, (string) $row->stock_value), '0.00')];
    }

    public static function warehouses(?array $categoryIds = null, ?int $warehouseId = null): Collection
    {
        $rows = InventoryMetrics::stockRows()
            ->join('products as distribution_products', 'distribution_products.product_id', '=', 'stock_balances.product_id')
            ->addSelect('distribution_products.price')
            ->when($categoryIds !== null, fn ($q) => $q->whereIntegerInRaw('distribution_products.category_id', $categoryIds))
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId));
        $totals = InventoryMetrics::totals($rows, ['warehouse_id'])->selectRaw(StockValue::sumSql('price', 'quantity').' AS stock_value');
        return DB::query()->fromSub($totals, 'distribution')->join('warehouses', 'warehouses.warehouse_id', '=', 'distribution.warehouse_id')
            ->select('distribution.*', 'warehouses.warehouse_name')->orderBy('warehouses.warehouse_name')->orderBy('warehouses.warehouse_id')->get();
    }
}
