<?php

namespace App\Queries;

use App\Models\{Product, User};
use App\Policies\ShipmentPolicy;
use App\Services\WarehouseStockAvailability;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Read projections only. Physical balances remain in stocks; placements and workflow rows are subsets. */
class InventoryMetrics
{
    public static function stockRows(): Builder
    {
        return DB::query()->fromSub(WarehouseStockAvailability::listingRows(), 'stock_balances')->select('stock_balances.*')
            ->selectRaw('CASE WHEN pickable_quantity IS NULL THEN NULL ELSE usable_quantity - assigned_quantity - staged_quantity - pending_putaway_quantity END AS loose_quantity');
    }

    /** A NULL availability in any contributing row makes the combined availability unknown, never a partial zero. */
    public static function totals(Builder $rows, array $groups = []): Builder
    {
        $query = DB::query()->fromSub($rows, 'metric_stock');
        foreach ($groups as $group) {
            if (!in_array($group, ['product_id', 'warehouse_id', 'category_id'], true)) throw new \InvalidArgumentException('Invalid metric grouping.');
            $query->addSelect($group)->groupBy($group);
        }
        $query->selectRaw('COUNT(*) AS rows_count, COUNT(DISTINCT product_id) AS products_count, COUNT(DISTINCT warehouse_id) AS warehouses_count')
            ->selectRaw('COUNT(*) - COUNT(pickable_quantity) AS unknown_count');
        foreach (['physical' => 'quantity', 'quarantined' => 'quarantined_quantity', 'assigned' => 'assigned_quantity',
            'inactive' => 'inactive_bin_quantity', 'reserved' => 'source_reserved_quantity', 'staged' => 'staged_quantity',
            'pending' => 'pending_putaway_quantity'] as $alias => $field) {
            $query->selectRaw("COALESCE(SUM({$field}), 0) AS {$alias}");
        }
        foreach (['available' => 'pickable_quantity', 'direct' => 'direct_issue_quantity', 'loose' => 'loose_quantity'] as $alias => $field) {
            $query->selectRaw("CASE WHEN COUNT(*) = COUNT({$field}) THEN COALESCE(SUM({$field}), 0) ELSE NULL END AS {$alias}");
        }
        return $query;
    }

    // Deliberately immediate-category inheritance: ancestors do not currently supply this business threshold.
    public static function productMinimumSql(): string
    {
        return 'COALESCE(products.min_stock_override, (SELECT categories.default_item_min_stock FROM categories WHERE categories.category_id = products.category_id))';
    }

    public static function products(?EloquentBuilder $query = null, ?array $warehouseIds = null): EloquentBuilder
    {
        $totals = self::totals(self::stockRows()->when($warehouseIds !== null, fn ($rows) => $rows->whereIntegerInRaw('warehouse_id', $warehouseIds)), ['product_id']);
        $available = 'CASE WHEN product_metrics.rows_count IS NULL THEN 0 ELSE product_metrics.available END';
        $minimum = self::productMinimumSql();
        if ($warehouseIds !== null) {
            $totals->selectRaw('SUM(min_quantity) AS local_minimum');
            $minimum = 'product_metrics.local_minimum';
        }
        return ($query ?? Product::query())->leftJoinSub($totals, 'product_metrics', 'product_metrics.product_id', '=', 'products.product_id')
            ->select('products.*')->selectRaw('COALESCE(product_metrics.physical, 0) AS total_stock, COALESCE(product_metrics.quarantined, 0) AS total_quarantined')
            ->selectRaw('CASE WHEN product_metrics.rows_count IS NULL THEN 0 ELSE product_metrics.available END AS total_available')
            ->selectRaw('COALESCE(product_metrics.unknown_count, 0) AS unknown_count, '.$minimum.' AS minimum_quantity')
            ->selectRaw("CASE WHEN product_metrics.unknown_count > 0 THEN 'unknown' WHEN COALESCE(product_metrics.physical, 0) = 0 THEN 'out' WHEN ({$available}) = 0 THEN 'unavailable' WHEN ({$available}) < {$minimum} THEN 'low' ELSE 'ok' END AS stock_state");
    }

    /** Only actually dispatched, not yet received cargo; a plan/reservation is never transit stock. */
    public static function transitRows(?User $actor = null): Builder
    {
        $legacy = DB::table('inventory_transfers')->where('status', 'pending')
            ->select('id', 'product_id', 'from_warehouse_id', 'to_warehouse_id', 'quantity')->selectRaw("'legacy' AS workflow");
        $current = DB::table('shipment_transit_items')->where('status', 'in_transit')->where('remaining_quantity', '>', 0)
            ->select('id', 'product_id', 'from_warehouse_id', 'to_warehouse_id', 'remaining_quantity as quantity')->selectRaw("'shipment' AS workflow");
        $rows = DB::query()->fromSub($legacy->unionAll($current), 'transit');
        if ($actor && $actor->role !== 'admin') {
            $policy = app(ShipmentPolicy::class);
            $rows->where(fn ($allowed) => $allowed
                ->whereIn('from_warehouse_id', $policy->originWarehouseIds($actor))
                ->orWhereIn('to_warehouse_id', $policy->receivingWarehouseIds($actor)));
        }
        return $rows;
    }

    public static function networkTotals(?int $productId = null): object
    {
        $physical = self::totals(self::stockRows()->when($productId !== null, fn ($q) => $q->where('product_id', $productId)));
        $transit = self::transitRows()->when($productId !== null, fn ($q) => $q->where('product_id', $productId))
            ->selectRaw('COALESCE(SUM(quantity), 0) AS quantity');
        return DB::query()->fromSub($physical, 'physical')->crossJoinSub($transit, 'transit')
            ->select('physical.*')->selectRaw('transit.quantity AS transit_quantity, physical.physical + transit.quantity AS network_quantity')->first();
    }
}
