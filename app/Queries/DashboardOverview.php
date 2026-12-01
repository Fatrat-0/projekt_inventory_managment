<?php

namespace App\Queries;

use App\Models\{InventoryMovement, InventoryTransfer, Product, Shipment, Stock, User, Warehouse};
use App\Policies\{InventoryTransferPolicy, ShipmentPolicy};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Read-only, bounded previews; counts and totals always cover the entire database. */
class DashboardOverview
{
    public const LIST_PREVIEW_LIMIT = 3;
    public const LIST_PAGE_SIZE = 25;
    public const PANEL_PAGES = [
        'product_alert_page' => ['data' => 'lowStockProducts', 'anchor' => 'product-alerts-title'],
        'category_alert_page' => ['data' => 'lowStockCategories', 'anchor' => 'category-alerts-title'],
        'transfer_page' => ['data' => 'pendingTransfers', 'anchor' => 'pending-title'],
        'movement_page' => ['data' => 'recentMovements', 'anchor' => 'recent-title'],
        'warehouse_page' => ['data' => 'warehouseStocks', 'anchor' => 'warehouse-stocks-title'],
        'replenishment_page' => ['data' => 'replenishments', 'anchor' => 'replenishment-title'],
    ];

    public static function productAlerts(): Builder
    {
        $minimum = InventoryMetrics::productMinimumSql();
        $available = 'CASE WHEN product_metrics.rows_count IS NULL THEN 0 ELSE product_metrics.available END';
        return InventoryMetrics::products()->selectRaw("({$minimum} - ({$available})) AS shortage")
            ->whereRaw("{$minimum} IS NOT NULL AND ({$available}) < {$minimum}");
    }

    public static function categoryAlerts(): \Illuminate\Support\Collection
    {
        return (new CategoryStatistics)->rows()->where('stock_status', 'low')->values();
    }

    public function data(int $days, array $pages = [], ?User $actor = null): array
    {
        return \App\Support\InventoryReadSnapshot::run(function () use ($days, $pages, $actor) {
            $asOf = now();
            $start = $asOf->copy()->startOfDay()->subDays($days - 1);
            $productAlerts = self::productAlerts();
            $categoryAlerts = self::categoryAlerts();
            $productCount = (clone $productAlerts)->count();
            $categoryCount = (clone $categoryAlerts)->count();
            $stock = InventoryMetrics::totals(InventoryMetrics::stockRows())->first();
            $warehouseTotals = InventoryMetrics::totals(InventoryMetrics::stockRows(), ['warehouse_id']);
            $warehouseStocks = Warehouse::query()->leftJoinSub($warehouseTotals, 'totals', 'totals.warehouse_id', '=', 'warehouses.warehouse_id')
                ->select('warehouses.*')->selectRaw('COALESCE(totals.physical, 0) AS physical, COALESCE(totals.quarantined, 0) AS quarantined, CASE WHEN totals.rows_count IS NULL THEN 0 ELSE totals.available END AS available')
                ->orderByDesc('physical')->orderBy('warehouses.warehouse_id');
            $warehousePeak = max(1, (int)DB::query()->fromSub($warehouseTotals, 'totals')->max('physical'));
            $replenishments = ReplenishmentSuggestions::query();
            $replenishmentCount = (clone $replenishments)->count();
            $pending = InventoryTransfer::where('status', 'pending');
            if ($actor) app(InventoryTransferPolicy::class)->visibleTo($pending, $actor);
            $pendingCount = (clone $pending)->count();
            $transit = InventoryMetrics::transitRows($actor)->selectRaw('COUNT(*) AS transfers_count, COALESCE(SUM(quantity), 0) AS quantity')->first();
            $pending->with(['product', 'fromWarehouse', 'toWarehouse', 'shipmentItem.stop.shipment'])->orderBy('created_at')->orderBy('id');
            $recent = InventoryMovement::with(['product', 'warehouse', 'user'])->where('created_at', '<=', $asOf)->orderByDesc('created_at')->orderByDesc('id');
            $movementCount = (clone $recent)->count();
            $shipmentQuery = Shipment::query();
            if ($actor && $actor->role !== 'admin') {
                $shipmentQuery->whereIn('origin_warehouse_id', app(ShipmentPolicy::class)->originWarehouseIds($actor));
            }
            $shipments = $shipmentQuery
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END), 0) AS in_transit, COALESCE(SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END), 0) AS drafts")->first();
            $activity = InventoryMovement::where('created_at', '>=', $start)->where('created_at', '<=', $asOf)
                ->selectRaw("DATE(created_at) AS day, SUM(CASE WHEN type = 'in' THEN 1 ELSE 0 END) AS in_count, SUM(CASE WHEN type = 'out' THEN 1 ELSE 0 END) AS out_count")
                ->selectRaw("SUM(CASE WHEN type = 'in' THEN quantity ELSE 0 END) AS in_quantity, SUM(CASE WHEN type = 'out' THEN quantity ELSE 0 END) AS out_quantity")
                ->groupByRaw('DATE(created_at)')->orderBy('day')->get()->keyBy('day');
            $dailyActivity = collect();
            for ($date = $start->copy(); $date->lte($asOf); $date->addDay()) {
                $row = $activity->get($date->toDateString());
                $dailyActivity->push(['date' => $date->toDateString(), 'label' => $date->format('m.d.'),
                    'in_count' => (int)($row?->in_count ?? 0), 'out_count' => (int)($row?->out_count ?? 0),
                    'in_quantity' => (int)($row?->in_quantity ?? 0), 'out_quantity' => (int)($row?->out_quantity ?? 0)]);
            }
            return [
                'days' => $days, 'asOf' => $asOf, 'periodStart' => $start,
                'totalProducts' => Product::count(), 'totalWarehouses' => Warehouse::count(),
                'stockSummary' => ['physical' => (int)$stock->physical, 'quarantined' => (int)$stock->quarantined, 'available' => $stock->available === null ? null : (int)$stock->available],
                'warehouseStocks' => $this->listPage($warehouseStocks, Warehouse::count(), (int)($pages['warehouse_page'] ?? 1), 'warehouse_page'),
                'warehousePeak' => $warehousePeak,
                'replenishmentCount' => $replenishmentCount,
                'replenishments' => $this->listPage($replenishments, $replenishmentCount, (int)($pages['replenishment_page'] ?? 1), 'replenishment_page'),
                'qualitySummary' => ReturnQualityListing::pendingSummary(),
                'lowStockProductCount' => $productCount, 'lowStockCategoryCount' => $categoryCount,
                'lowStockProducts' => $this->listPage($productAlerts->with('category')->orderByDesc('shortage')->orderBy('products.product_id'), $productCount, (int)($pages['product_alert_page'] ?? 1), 'product_alert_page'),
                'lowStockCategories' => $this->listPage($categoryAlerts->sort(fn ($a, $b) => $b->shortage <=> $a->shortage ?: $a->getKey() <=> $b->getKey())->values(), $categoryCount, (int)($pages['category_alert_page'] ?? 1), 'category_alert_page'),
                'transitSummary' => ['count' => (int)$transit->transfers_count, 'quantity' => (int)$transit->quantity],
                'shipmentSummary' => ['in_transit' => (int)$shipments->in_transit, 'drafts' => (int)$shipments->drafts],
                'pendingTransfers' => $this->listPage($pending, $pendingCount, (int)($pages['transfer_page'] ?? 1), 'transfer_page'),
                'recentMovements' => $this->listPage($recent, $movementCount, (int)($pages['movement_page'] ?? 1), 'movement_page'),
                'dailyActivity' => $dailyActivity, 'activityPeak' => max(1, $dailyActivity->max(fn ($row) => $row['in_count'] + $row['out_count'])),
                'activitySummary' => ['count' => $dailyActivity->sum('in_count') + $dailyActivity->sum('out_count'),
                    'in_quantity' => $dailyActivity->sum('in_quantity'), 'out_quantity' => $dailyActivity->sum('out_quantity')],
            ];
        });
    }

    private function listPage(Builder|\Illuminate\Database\Query\Builder|\Illuminate\Support\Collection $query, int $total, int $requested, string $name): LengthAwarePaginator
    {
        $page = min(max(1, $requested), max(1, (int)ceil($total / self::LIST_PAGE_SIZE)));
        $items = $query instanceof \Illuminate\Support\Collection ? $query->forPage($page, self::LIST_PAGE_SIZE)->values() : $query->forPage($page, self::LIST_PAGE_SIZE)->get();
        return new LengthAwarePaginator($items, $total, self::LIST_PAGE_SIZE, $page,
            ['pageName' => $name, 'path' => route('dashboard')]);
    }
}
