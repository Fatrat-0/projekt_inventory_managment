<?php

namespace App\Queries;

use App\Models\{Category, User};
use App\Support\{CategoryTree, InventoryReadSnapshot, StockValue};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Aggregate stock in SQL, then roll up category totals once, bottom-up. Never loads products or stock records. */
class CategoryStatistics
{
    private ?\App\Support\BusinessReadAccess $readAccess = null;
    private bool $network = false;

    public const QUANTITIES = ['physical', 'available', 'direct', 'assigned', 'inactive', 'reserved', 'staged', 'pending', 'quarantined', 'loose', 'transit', 'products_count', 'low_products_count'];
    public const STATUSES = ['low' => 'Minimum alatt', 'ok' => 'Minimumot eléri', 'unset' => 'Nincs minimum', 'unknown' => 'Nem állapítható meg'];

    public static function emptyMetrics(): array
    {
        return array_fill_keys(self::QUANTITIES, 0) + ['stock_value' => '0.00'];
    }

    /** Only addition of the common metrics; availability and money preserve unknown values. */
    public static function combine(array $left, array $right): array
    {
        foreach (self::QUANTITIES as $key) $left[$key] = $left[$key] === null || $right[$key] === null ? null : $left[$key] + $right[$key];
        $left['stock_value'] = $left['stock_value'] === null || $right['stock_value'] === null ? null : StockValue::add($left['stock_value'], $right['stock_value']);
        return $left;
    }

    public function rows(?int $warehouseId = null, ?User $actor = null): Collection
    {
        $current = \App\Support\BusinessReadAccess::current();
        $this->readAccess = $actor && (!$current || !$current->actor->is($actor)) ? \App\Support\BusinessReadAccess::capture($actor) : $current;
        $this->network = (!$actor || ($current && $current->actor->is($actor))) && (bool) request()->attributes->get('business-read-network');
        return InventoryReadSnapshot::run(function () use ($warehouseId, $actor) {
            $categories = Category::orderBy('category_id')->get()->keyBy('category_id');
            if ($categories->isEmpty()) return $categories;
            $tree = new CategoryTree($categories);
            $catalog = DB::query()->fromSub(InventoryMetrics::products(null, $this->readIds($warehouseId))->when($this->readIds($warehouseId) !== null, fn($q)=>$q->whereHas('stocks',fn($s)=>$s->whereIntegerInRaw('warehouse_id',$this->readIds($warehouseId))))->toBase(), 'catalog')->select('category_id')
                ->selectRaw('COUNT(*) AS products_count, SUM(CASE WHEN minimum_quantity IS NOT NULL AND total_available < minimum_quantity THEN 1 ELSE 0 END) AS low_products_count')
                ->groupBy('category_id')->get()->keyBy('category_id');
            $globalDirect = $this->direct(null, $actor, $categories, $catalog);
            $localDirect = $warehouseId === null ? $globalDirect : $this->direct($warehouseId, $actor, $categories, $catalog);
            [$global, $invalid] = $this->rollUp($categories, $globalDirect);
            [$local] = $warehouseId === null ? [$global] : $this->rollUp($categories, $localDirect);

            foreach ($categories as $id => $category) {
                $minimum = $category->aggregate_min_stock;
                if ($this->readAccess && !$this->network && !$this->readAccess->admin()) { $minimum = null; $category->setAttribute('aggregate_min_stock', null); }
                $available = $global[$id]['available'];
                $state = isset($invalid[$id]) || $available === null ? 'unknown' : ($minimum === null ? 'unset' : ($available < $minimum ? 'low' : 'ok'));
                $category->setAttribute('metrics', $local[$id]);
                $category->setAttribute('direct_metrics', $localDirect[$id]);
                $category->setAttribute('global_metrics', $global[$id]);
                $category->setAttribute('path', $tree->path($id));
                $category->setAttribute('stock_status', $state);
                $category->setAttribute('hierarchy_issue', isset($invalid[$id]));
                // Compatibility aliases for the existing dashboard row and shortage order.
                $category->setAttribute('total_stock', $global[$id]['physical']);
                $category->setAttribute('total_quarantined', $global[$id]['quarantined']);
                $category->setAttribute('total_available', $available);
                $category->setAttribute('shortage', $state === 'low' ? (int) $minimum - $available : 0);
            }
            $descendantLows = [];
            foreach ($categories->where('stock_status', 'low') as $low) {
                $parent = $low->parent_id; $visited = [$low->getKey() => true];
                while ($parent !== null && $categories->has($parent) && !isset($visited[$parent])) {
                    $visited[$parent] = true; $descendantLows[$parent] = ($descendantLows[$parent] ?? 0) + 1;
                    $parent = $categories[$parent]->parent_id;
                }
            }
            foreach ($categories as $id => $category) $category->setAttribute('low_descendant_count', $descendantLows[$id] ?? 0);
            return $categories;
        });
    }

    private function direct(?int $warehouseId, ?User $actor, Collection $categories, Collection $catalog): array
    {
        $stock = InventoryMetrics::stockRows()->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->join('products as metric_products', 'metric_products.product_id', '=', 'stock_balances.product_id')
            ->addSelect('metric_products.category_id', 'metric_products.price')->when($this->readIds($warehouseId) !== null,fn($q)=>$q->whereIntegerInRaw('stock_balances.warehouse_id',$this->readIds($warehouseId)));
        $balances = InventoryMetrics::totals($stock, ['category_id'])->when($this->readAccess?->values() ?? true,fn($q)=>$q->selectRaw(StockValue::sumSql('price', 'quantity').' AS stock_value'),fn($q)=>$q->selectRaw('NULL AS stock_value'))->get()->keyBy('category_id');
        $transit = InventoryMetrics::transitRows()->when($this->readIds($warehouseId) !== null,fn($q)=>$q->where(fn($q)=>$q->whereIntegerInRaw('from_warehouse_id',$this->readIds($warehouseId))->orWhereIntegerInRaw('to_warehouse_id',$this->readIds($warehouseId))))->when($warehouseId !== null, fn ($q) => $q->where('to_warehouse_id', $warehouseId))
            ->join('products as transit_products', 'transit_products.product_id', '=', 'transit.product_id')
            ->select('transit_products.category_id')->selectRaw('SUM(transit.quantity) AS quantity')->groupBy('transit_products.category_id')->get()->keyBy('category_id');
        $direct = [];
        foreach ($categories as $id => $category) {
            $metrics = self::emptyMetrics();
            if ($row = $balances->get($id)) {
                foreach (['physical', 'available', 'direct', 'assigned', 'inactive', 'reserved', 'staged', 'pending', 'quarantined', 'loose', 'products_count'] as $key) {
                    $metrics[$key] = $row->$key === null ? null : (int) $row->$key;
                }
                $metrics['stock_value'] = $row->stock_value === null ? null : StockValue::add('0', (string) $row->stock_value);
            }
            if ($warehouseId === null) $metrics['products_count'] = (int) ($catalog->get($id)?->products_count ?? 0);
            $metrics['low_products_count'] = (int) ($catalog->get($id)?->low_products_count ?? 0); // Product thresholds remain global.
            $metrics['transit'] = (int) ($transit->get($id)?->quantity ?? 0);
            $direct[$id] = $metrics;
        }
        return $direct;
    }

    private function readIds(?int $warehouseId): ?array
    {
        $access = $this->readAccess;
        if (!$access || $access->admin() || $this->network) return $warehouseId === null ? null : [$warehouseId];
        $ids = request()->routeIs('categories.statistics','reports.category') ? $access->analysisIds() : $access->warehouseIds();
        if ($warehouseId !== null) { abort_unless(in_array($warehouseId,$ids,true),404); return [$warehouseId]; }
        return $ids;
    }

    public function rollUp(Collection $categories, array $direct): array
    {
        $totals = $direct;
        $remaining = array_fill_keys($categories->keys()->all(), 0);
        foreach ($categories as $category) if (isset($remaining[$category->parent_id])) $remaining[$category->parent_id]++;
        $queue = array_keys(array_filter($remaining, fn ($count) => $count === 0));
        $processed = [];
        for ($index = 0; $index < count($queue); $index++) {
            $id = $queue[$index]; $processed[$id] = true;
            $parent = $categories[$id]->parent_id;
            if ($parent === null || !$categories->has($parent)) continue;
            $totals[$parent] = self::combine($totals[$parent], $totals[$id]);
            if (--$remaining[$parent] === 0) $queue[] = (int) $parent;
        }
        $invalid = array_diff_key($remaining, $processed);
        foreach ($invalid as $id => $count) $totals[$id] = array_fill_keys(array_keys(self::emptyMetrics()), null);
        return [$totals, $invalid];
    }
}
