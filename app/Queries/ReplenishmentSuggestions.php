<?php

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Independent proposals, never reservations or a combined allocation plan. */
class ReplenishmentSuggestions
{
    public static function query(?array $warehouseIds = null): Builder
    {
        $warehouseIds ??= \App\Support\BusinessReadAccess::current()?->warehouseIds();
        $incoming = InventoryMetrics::transitRows()->select('product_id', 'to_warehouse_id')
            ->selectRaw('SUM(quantity) AS incoming_quantity')->groupBy('product_id', 'to_warehouse_id');
        $candidateSurplus = self::donorSurplus('candidate');
        $sourceSurplus = self::donorSurplus('source');
        $donor = DB::query()->fromSub(InventoryMetrics::stockRows(), 'candidate')->select('candidate.id')
            ->when($warehouseIds !== null,fn($q)=>$q->whereIntegerInRaw('candidate.warehouse_id',$warehouseIds))->whereColumn('candidate.product_id', 'target.product_id')->whereColumn('candidate.warehouse_id', '!=', 'target.warehouse_id')
            ->whereRaw("{$candidateSurplus} > 0")
            ->orderByRaw("{$candidateSurplus} DESC")->orderBy('candidate.id')->limit(1);
        $need = 'CAST(target.min_quantity AS SIGNED) - target.pickable_quantity - COALESCE(incoming.incoming_quantity, 0)';
        $targets = DB::query()->fromSub(InventoryMetrics::stockRows(), 'target')->join('products', 'products.product_id', '=', 'target.product_id')
            ->join('warehouses as destination', 'destination.warehouse_id', '=', 'target.warehouse_id')
            ->leftJoinSub($incoming, 'incoming', fn ($join) => $join->on('incoming.product_id', '=', 'target.product_id')->on('incoming.to_warehouse_id', '=', 'target.warehouse_id'))
            ->whereRaw("{$need} > 0")->when($warehouseIds !== null,fn($q)=>$q->whereIntegerInRaw('target.warehouse_id',$warehouseIds))
            ->select('target.id', 'target.product_id', 'target.warehouse_id', 'target.min_quantity', 'products.product_name', 'products.sku', 'destination.warehouse_name')
            ->selectRaw("target.pickable_quantity AS available, COALESCE(incoming.incoming_quantity, 0) AS incoming, {$need} AS shortage")
            ->selectSub($donor, 'source_stock_id');
        return DB::query()->fromSub($targets, 'needs')->leftJoinSub(InventoryMetrics::stockRows(), 'source', 'source.id', '=', 'needs.source_stock_id')
            ->leftJoin('warehouses as origin', 'origin.warehouse_id', '=', 'source.warehouse_id')->select('needs.*')
            ->addSelect('source.warehouse_id as source_warehouse_id', 'origin.warehouse_name as source_warehouse_name')
            ->selectRaw("{$sourceSurplus} AS surplus")->orderByDesc('needs.shortage')->orderBy('needs.id');
    }

    /** All eligible donors for a scoped detail, using exactly the dashboard's donor rule. */
    public static function donors(int $productId, int $targetWarehouseId, array $warehouseIds): Builder
    {
        $surplus=self::donorSurplus('source');
        return DB::query()->fromSub(InventoryMetrics::stockRows(),'source')->join('warehouses','warehouses.warehouse_id','=','source.warehouse_id')
            ->where('source.product_id',$productId)->where('source.warehouse_id','!=',$targetWarehouseId)->whereIn('source.warehouse_id',$warehouseIds)
            ->whereRaw("{$surplus} > 0")->select('source.warehouse_id','warehouses.warehouse_name','source.min_quantity','source.pickable_quantity','source.direct_issue_quantity')
            ->selectRaw("{$surplus} AS surplus")->orderByDesc('surplus')->orderBy('source.id');
    }

    private static function donorSurplus(string $stock): string
    {
        $surplus = "({$stock}.pickable_quantity - CAST({$stock}.min_quantity AS SIGNED))";
        return "CASE WHEN {$stock}.direct_issue_quantity < {$surplus} THEN {$stock}.direct_issue_quantity ELSE {$surplus} END";
    }
}
