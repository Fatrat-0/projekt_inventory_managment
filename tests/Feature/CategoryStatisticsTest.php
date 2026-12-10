<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Stock, User, Warehouse, WarehouseLocation};
use App\Queries\{CategoryStatistics, CategoryStatisticsListing, DashboardOverview, WarehouseStatistics};
use App\Services\InventoryService;
use App\Support\WarehouseStatisticsReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CategoryStatisticsTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;
    private Warehouse $warehouse;
    private Category $root;
    private Category $child;
    private Category $leaf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->actor = User::factory()->create(['role' => 'admin']));
        $this->warehouse = Warehouse::create(['warehouse_name' => 'Központ']);
        $this->root = Category::create(['category_name' => 'Gépek', 'aggregate_min_stock' => 55]);
        $this->child = Category::create(['category_name' => 'Fúrók', 'parent_id' => $this->root->getKey(), 'aggregate_min_stock' => 50]);
        $this->leaf = Category::create(['category_name' => 'Akkus', 'parent_id' => $this->child->getKey(), 'aggregate_min_stock' => 31]);
    }

    private function product(Category $category, int $quantity, string $price = '0.29', ?Warehouse $warehouse = null): Product
    {
        $product = Product::create(['category_id' => $category->getKey(), 'product_name' => 'Kategóriapróba', 'sku' => (string) Str::uuid(), 'price' => $price]);
        Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => ($warehouse ?? $this->warehouse)->getKey(), 'quantity' => $quantity]);
        return $product;
    }

    private function listing(array $filters = []): array
    {
        return (new CategoryStatisticsListing(new Request($filters)))->data($this->actor);
    }

    public function test_multilevel_direct_and_subtree_totals_and_summary_union_do_not_double_count(): void
    {
        $this->product($this->root, 10); $this->product($this->child, 20); $this->product($this->leaf, 30);
        $data = $this->listing(); $rows = $data['categories'];
        $this->assertSame([10,20,30], $rows->map(fn ($row) => $row->direct_metrics['physical'])->values()->all());
        $this->assertSame([60,50,30], $rows->map(fn ($row) => $row->metrics['physical'])->values()->all());
        $this->assertSame(60, $data['summary']['physical']);
        $this->assertSame(3, $data['summary']['products_count']);
        $this->assertSame('17.40', $data['summary']['stock_value']);
        $this->assertSame('17.40', $rows[$this->root->getKey()]->metrics['stock_value']);
        $this->assertSame(1, $data['lowCount']);
        $this->assertSame([$this->leaf->getKey()], DashboardOverview::categoryAlerts()->pluck('category_id')->all());
        $this->assertSame(50, $this->listing(['category_id' => $this->child->getKey()])['summary']['physical']);
    }

    public function test_warehouse_filter_changes_stock_but_never_the_global_category_alert(): void
    {
        $product = $this->product($this->leaf, 5);
        $other = Warehouse::create(['warehouse_name' => 'Másik']);
        Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $other->getKey(), 'quantity' => 100]);
        $local = $this->listing(['warehouse_id' => $this->warehouse->getKey()]);
        $this->assertSame(5, $local['summary']['physical']);
        $this->assertSame(5, $local['categories'][$this->leaf->getKey()]->metrics['available']);
        $this->assertSame(105, $local['categories'][$this->leaf->getKey()]->global_metrics['available']);
        $this->assertSame('ok', $local['categories'][$this->leaf->getKey()]->stock_status);
        $this->assertSame(0, $local['lowCount']);
        $this->assertSame(1, $local['summary']['products_count']);
        $this->get(route('categories.statistics', ['warehouse_id' => $this->warehouse->getKey()]))->assertOk()->assertSee('továbbra is globális');
    }

    public function test_empty_missing_zero_exact_and_unknown_keep_their_distinct_meanings(): void
    {
        $this->root->update(['aggregate_min_stock' => null]); $this->child->update(['aggregate_min_stock' => 0]);
        $missing = Product::create(['category_id' => $this->leaf->getKey(), 'product_name' => 'Még nincs készlet', 'sku' => 'MISSING-CATEGORY', 'price' => 1, 'min_stock_override' => 5]);
        $rows = (new CategoryStatistics)->rows();
        $this->assertSame('unset', $rows[$this->root->getKey()]->stock_status);
        $this->assertSame('ok', $rows[$this->child->getKey()]->stock_status);
        $this->assertSame('low', $rows[$this->leaf->getKey()]->stock_status);
        $this->assertSame(1, $rows[$this->root->getKey()]->metrics['products_count']);
        $this->assertSame(1, $rows[$this->root->getKey()]->metrics['low_products_count']);
        $this->product($this->leaf, 31);
        $this->assertSame('ok', (new CategoryStatistics)->rows()[$this->leaf->getKey()]->stock_status);
        $stock = Stock::sole();
        $bin = WarehouseLocation::create(['warehouse_id' => $this->warehouse->getKey(), 'code' => 'BAD', 'name' => 'Eltérő', 'kind' => 'shelf', 'max_weight_grams' => 10000]);
        $bin->placements()->create(['stock_id' => $stock->id, 'quantity' => 32, 'cargo_weight_grams' => 1000, 'pallet_slots' => 0]);
        $data = $this->listing();
        $this->assertNull($data['summary']['available']);
        $this->assertSame(31, $data['summary']['physical']);
        $this->assertSame('unknown', $data['categories'][$this->root->getKey()]->stock_status);
        $this->assertNull($data['categories'][$this->child->getKey()]->metrics['available']);
        $this->assertSame(0, $data['lowCount']);
        $this->get(route('categories.statistics'))->assertOk()->assertSee('Nem állapítható meg');
    }

    public function test_reclassification_and_moving_a_branch_update_totals_without_mutating_stock(): void
    {
        $product = $this->product($this->leaf, 30);
        $other = Category::create(['category_name' => 'Másik ág']);
        $this->assertSame(30, (new CategoryStatistics)->rows()[$this->root->getKey()]->metrics['physical']);
        $this->child->update(['parent_id' => $other->getKey()]);
        $rows = (new CategoryStatistics)->rows();
        $this->assertSame(0, $rows[$this->root->getKey()]->metrics['physical']);
        $this->assertSame(30, $rows[$other->getKey()]->metrics['physical']);
        $product->update(['category_id' => $this->root->getKey()]);
        $rows = (new CategoryStatistics)->rows();
        $this->assertSame(30, $rows[$this->root->getKey()]->metrics['physical']);
        $this->assertSame(0, $rows[$other->getKey()]->metrics['physical']);
        $this->assertSame(30, Stock::sole()->quantity);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_transit_is_actual_visible_and_scoped_to_destination_once(): void
    {
        $product = $this->product($this->leaf, 100);
        $destination = Warehouse::create(['warehouse_name' => 'Fogadó']);
        $service = app(InventoryService::class);
        $transfer = $service->startTransfer(['product_id' => $product->getKey(), 'from_warehouse_id' => $this->warehouse->getKey(), 'to_warehouse_id' => $destination->getKey(), 'quantity' => 20, 'user_id' => $this->actor->id]);
        $global = $this->listing();
        $this->assertSame(80, $global['summary']['physical']); $this->assertSame(20, $global['summary']['transit']);
        $this->assertSame(20, $global['categories'][$this->root->getKey()]->metrics['transit']);
        $this->assertSame(0, $this->listing(['warehouse_id' => $this->warehouse->getKey()])['summary']['transit']);
        $this->assertSame(20, $this->listing(['warehouse_id' => $destination->getKey()])['summary']['transit']);
        $manager = User::factory()->create(['role' => 'manager']);
        $this->assertSame(0, (new CategoryStatistics)->rows(null, $manager)[$this->root->getKey()]->metrics['transit']);
        $this->assertSame(20, $this->actingAs($manager)->get(route('categories.statistics'))->assertOk()->viewData('analytics')['summary']['transit']); // Membershipless manager defaults to the explicit network aggregate.
        $manager->addWarehouseMembership($destination->getKey(), ['receiving_operator']);
        $this->assertSame(20, (new CategoryStatistics)->rows(null, $manager)[$this->root->getKey()]->metrics['transit']);
        $this->assertSame(20, $this->get(route('categories.statistics'))->assertOk()->viewData('analytics')['summary']['transit']);
        $this->actingAs($this->actor);
        $service->finalizeTransfer($transfer, true);
        $this->assertSame(0, $this->listing()['summary']['transit']);
        $this->assertSame(100, $this->listing()['summary']['physical']);
    }

    public function test_tree_search_keeps_context_and_sorting_keeps_siblings_together(): void
    {
        $this->product($this->root, 10); $this->product($this->child, 20); $this->product($this->leaf, 30);
        $data = $this->listing(['search' => 'gepek akkus']);
        $this->assertSame([$this->leaf->getKey()], $data['rows']->pluck('category_id')->all());
        $this->assertSame([$this->root->getKey(), $this->child->getKey(), $this->leaf->getKey()], $data['outline']->pluck('category_id')->all());
        $this->assertSame([true,true,false], $data['outline']->pluck('is_context')->all());
        $this->assertSame(30, $data['summary']['physical']);
        $sibling = Category::create(['category_name' => 'Zárt ág', 'parent_id' => $this->root->getKey()]); $this->product($sibling, 100);
        $data = $this->listing(['sort_by' => 'physical', 'sort_dir' => 'desc']);
        $this->assertSame([$this->root->getKey(), $sibling->getKey(), $this->child->getKey(), $this->leaf->getKey()], $data['outline']->pluck('category_id')->all());
    }

    public function test_batch_queries_handle_a_deep_tree_and_large_decimal_values_without_n_plus_one(): void
    {
        DB::enableQueryLog(); (new CategoryStatistics)->rows(); $small = count(DB::getQueryLog());
        $parent = $this->leaf;
        for ($i = 0; $i < 150; $i++) $parent = Category::create(['category_name' => 'Mély '.$i, 'parent_id' => $parent->getKey()]);
        $this->product($parent, 2147483647, '99999999.99');
        $this->product($parent, 3, '0.29');
        DB::flushQueryLog(); $rows = (new CategoryStatistics)->rows(); $large = count(DB::getQueryLog()); DB::disableQueryLog();
        $this->assertSame($small, $large);
        $this->assertLessThanOrEqual(6, $large);
        $this->assertSame(2147483650, $rows[$this->root->getKey()]->metrics['physical']);
        $this->assertSame('214748364678525164.40', $rows[$this->root->getKey()]->metrics['stock_value']);
        $this->assertSame(2, $rows[$this->root->getKey()]->metrics['products_count']);
    }

    public function test_legacy_cycle_is_finite_and_never_presents_a_partial_subtree_as_complete(): void
    {
        $this->product($this->leaf, 30);
        $this->root->update(['parent_id' => $this->child->getKey()]);
        $data = $this->listing();
        $this->assertCount(3, $data['outline']);
        $this->assertSame(2, $data['issueCount']);
        $this->assertNull($data['categories'][$this->root->getKey()]->metrics['physical']);
        $this->assertSame(30, $data['summary']['physical']);
        $this->get(route('categories.statistics'))->assertOk()->assertSee('körkörös kategóriakapcsolat');
    }

    public function test_protected_and_inactive_stock_matches_the_shared_warehouse_statistics(): void
    {
        $product = $this->product($this->leaf, 100);
        $stock = Stock::sole(); $stock->update(['quarantined_quantity' => 10]);
        foreach ([['A', true, 30], ['B', false, 20]] as [$code, $active, $quantity]) {
            $bin = $this->warehouse->storageLocations()->create(['code' => $code, 'name' => $code, 'kind' => 'shelf', 'active' => $active, 'max_weight_grams' => 100000]);
            $bin->placements()->create(['stock_id' => $stock->id, 'quantity' => $quantity, 'cargo_weight_grams' => 1000, 'pallet_slots' => 0]);
        }
        app(InventoryService::class)->receiveManual(['product_id' => $product->getKey(), 'warehouse_id' => $this->warehouse->getKey(), 'user_id' => $this->actor->id, 'quantity' => 7], (string) Str::uuid());
        $target = Warehouse::create(['warehouse_name' => 'Kitárolási cél']);
        $intents = app(\App\Services\TransferIntentService::class);
        $created = $intents->create($this->actor, ['operation_key' => (string) Str::uuid(), 'product_id' => $product->getKey(), 'from_warehouse_id' => $this->warehouse->getKey(), 'to_warehouse_id' => $target->getKey(), 'quantity' => 5]);
        $intent = \App\Models\TransferIntent::findOrFail($created['intent']['id']);
        $intents->approve($this->actor, $intent, ['operation_key' => (string) Str::uuid(), 'version' => $intent->version]);
        app(\App\Services\TransferStockReservationService::class)->reserve($this->actor, $intent, ['operation_key' => (string) Str::uuid(), 'version' => $intent->refresh()->version]);
        $tasks = app(\App\Services\WarehouseTransferTaskService::class);
        $tasks->create($this->actor, $intent, ['operation_key' => (string) Str::uuid(), 'version' => $intent->refresh()->version]);
        $tasks->pick($this->actor, $intent, ['operation_key' => (string) Str::uuid(), 'version' => $intent->refresh()->version,
            'quantity' => 2, 'source_allocations' => [['source_type' => 'unassigned', 'location_id' => null, 'quantity' => 2]],
            'unassigned_confirmation' => ['found' => true, 'description' => 'Kiadási területen ellenőrizve.']]);
        $metrics = (new CategoryStatistics)->rows($this->warehouse->getKey(), $this->actor)[$this->root->getKey()]->metrics;
        foreach (['physical' => 107, 'available' => 65, 'direct' => 38, 'assigned' => 50, 'inactive' => 20, 'reserved' => 3, 'staged' => 2, 'pending' => 7, 'quarantined' => 10, 'loose' => 38, 'transit' => 0, 'products_count' => 1, 'stock_value' => '31.03'] as $key => $expected) {
            $this->assertSame($expected, $metrics[$key], $key);
        }
        $warehouse = WarehouseStatistics::reportRows($this->warehouse->getKey())->sole();
        $this->assertSame($metrics['physical'], (int) $warehouse->physical_units);
        $this->assertSame($metrics['assigned'], (int) $warehouse->assigned_units);
        $this->assertSame($metrics['staged'], (int) $warehouse->staged_units);
        $this->assertSame($metrics['pending'], (int) $warehouse->pending_units);
        $report = new WarehouseStatisticsReport(collect([$warehouse]), false);
        $this->assertSame([50, 38, 10, 2, 7], $report->charts['stock']['parts']);
    }

    public function test_large_catalog_is_grouped_once_and_distinct_products_are_not_stock_rows(): void
    {
        DB::enableQueryLog(); (new CategoryStatistics)->rows($this->warehouse->getKey()); $small = count(DB::getQueryLog());
        $other = Warehouse::create(['warehouse_name' => 'Második raktár']);
        $products = [];
        for ($i = 0; $i < 1200; $i++) $products[] = ['category_id' => $this->leaf->getKey(), 'sku' => 'BULK-CAT-'.$i, 'product_name' => 'Tömeges termék '.$i, 'price' => '0.29'];
        foreach (array_chunk($products, 400) as $chunk) DB::table('products')->insert($chunk);
        $stocks = [];
        foreach (Product::pluck('product_id') as $id) foreach ([[$this->warehouse, 10], [$other, 20]] as [$warehouse, $quantity]) $stocks[] = ['product_id' => $id, 'warehouse_id' => $warehouse->getKey(), 'quantity' => $quantity];
        foreach (array_chunk($stocks, 400) as $chunk) DB::table('stocks')->insert($chunk);
        DB::flushQueryLog(); $rows = (new CategoryStatistics)->rows($this->warehouse->getKey()); $large = count(DB::getQueryLog()); DB::disableQueryLog();
        $this->assertSame($small, $large);
        $this->assertLessThanOrEqual(8, $large);
        $metrics = $rows[$this->root->getKey()];
        $this->assertSame(1200, $metrics->metrics['products_count']);
        $this->assertSame(12000, $metrics->metrics['physical']);
        $this->assertSame(36000, $metrics->global_metrics['physical']);
        $this->assertSame(1200, $metrics->global_metrics['products_count']);
        $this->assertSame('10440.00', $metrics->global_metrics['stock_value']);
    }

    public function test_permissions_invalid_filters_and_flat_pagination_use_existing_boundaries(): void
    {
        $this->get(route('categories.statistics'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Kategóriamodul nézetei');
        $this->getJson(route('categories.statistics', ['warehouse_id' => 999999]))->assertNotFound();
        $this->getJson(route('categories.statistics', ['mode' => 'bad']))->assertUnprocessable()->assertJsonPath('errors.mode.0', 'Válassz hierarchikus vagy lapos nézetet.');
        $this->get(route('categories.statistics', ['mode' => 'bad']))->assertRedirect(route('categories.statistics'));
        foreach (range(1, 24) as $n) Category::create(['category_name' => 'Lapos '.$n]);
        $this->get(route('categories.statistics', ['mode' => 'flat', 'per_page' => 15, 'page' => 99]))->assertRedirect();
        $this->assertCount(15, (new CategoryStatisticsListing(new Request(['mode' => 'flat', 'per_page' => 15])))->data($this->actor)['rows']->items());
        $this->actingAs(User::factory()->create(['role' => 'manager']))->get(route('categories.statistics'))->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'worker']))->getJson(route('categories.statistics'))->assertForbidden();
        $this->actor->forceFill(['deactivated_at' => now()])->save();
        $this->actingAs($this->actor)->getJson(route('categories.statistics'))->assertUnauthorized();
    }

    public function test_flat_sort_uses_exact_money_secondary_direction_stable_ids_and_unknowns_last(): void
    {
        $ids = [];
        foreach (['0.29','0.30','0.30'] as $index => $price) {
            $category = Category::create(['category_name' => 'Ár '.$index]);
            $this->product($category, 1, $price); $ids[] = $category->getKey();
        }
        $data = $this->listing(['mode' => 'flat', 'search' => 'Ár', 'sort_by' => 'physical', 'sort_dir' => 'asc', 'then_by' => 'stock_value', 'then_dir' => 'desc']);
        $this->assertSame([$ids[1],$ids[2],$ids[0]], $data['rows']->pluck('category_id')->all());
        $unknown = Category::create(['category_name' => 'Ismeretlen']); $this->product($unknown, 1);
        $stock = Stock::whereHas('product', fn ($q) => $q->where('category_id', $unknown->getKey()))->sole();
        $bin = $this->warehouse->storageLocations()->create(['code' => 'UNKNOWN-SORT', 'name' => 'Hibás elhelyezés', 'kind' => 'shelf', 'max_weight_grams' => 10000]);
        $bin->placements()->create(['stock_id' => $stock->id, 'quantity' => 2, 'cargo_weight_grams' => 100, 'pallet_slots' => 0]);
        foreach (['asc','desc'] as $direction) {
            $rows = $this->listing(['mode' => 'flat', 'sort_by' => 'available', 'sort_dir' => $direction])['rows'];
            $this->assertSame($unknown->getKey(), $rows->last()->getKey());
        }
    }
}
