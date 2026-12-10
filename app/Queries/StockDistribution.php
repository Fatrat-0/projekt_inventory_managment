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
            'stock_value' => $rows->contains(fn($row)=>$row->stock_value === null) ? null : $rows->reduce(fn ($sum, $row) => StockValue::add($sum, (string) $row->stock_value), '0.00')];
    }

    public static function warehouses(?array $categoryIds = null, ?int $warehouseId = null): Collection
    {
        $access = \App\Support\BusinessReadAccess::current();
        if ($warehouseId !== null) $access?->assertWarehouse($warehouseId);
        $network = (bool)request()->attributes->get('business-read-network');
        $rows = InventoryMetrics::stockRows()
            ->join('products as distribution_products', 'distribution_products.product_id', '=', 'stock_balances.product_id')
            ->addSelect('distribution_products.price')->when($access && !$network,fn($q)=>$access->local($q,'stock_balances.warehouse_id'))
            ->when($categoryIds !== null, fn ($q) => $q->whereIntegerInRaw('distribution_products.category_id', $categoryIds))
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId));
        $totals = InventoryMetrics::totals($rows, ['warehouse_id'])->when($access?->values() ?? true,fn($q)=>$q->selectRaw(StockValue::sumSql('price', 'quantity').' AS stock_value'),fn($q)=>$q->selectRaw('NULL AS stock_value'));
        $result = DB::query()->fromSub($totals, 'distribution')->join('warehouses', 'warehouses.warehouse_id', '=', 'distribution.warehouse_id')
            ->select('distribution.*', 'warehouses.warehouse_name')->orderBy('warehouses.warehouse_name')->orderBy('warehouses.warehouse_id')->get();
        if ($network) {
            $summary=self::summary($result);
            return collect([(object)(['warehouse_id'=>null,'warehouse_name'=>'Teljes raktárhálózat – összesített nézet']+$summary)]);
        }
        return $result;
    }
}
