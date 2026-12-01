<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Stock, User, Warehouse};
use App\Queries\{CategoryAnalytics, CategoryStatistics, CategoryStatisticsListing, StockDistribution};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;
    private Warehouse $warehouse;
    private Category $root;
    private Category $child;
    private Category $leaf;
    private Category $sibling;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->actor = User::factory()->create(['role' => 'admin']));
        $this->warehouse = Warehouse::create(['warehouse_name' => 'Központ']);
        $this->root = Category::create(['category_name' => 'Gépek', 'aggregate_min_stock' => 100]);
        $this->child = Category::create(['category_name' => 'Fúrók', 'aggregate_min_stock' => 60, 'parent_id' => $this->root->getKey()]);
        $this->leaf = Category::create(['category_name' => 'Akkus', 'aggregate_min_stock' => 25, 'parent_id' => $this->child->getKey()]);
        $this->sibling = Category::create(['category_name' => 'Fúrók', 'aggregate_min_stock' => 30, 'parent_id' => $this->root->getKey()]);
        foreach ([[$this->root,20,5],[$this->child,40,5],[$this->leaf,25,5],[$this->sibling,50,10]] as [$category,$quantity,$quarantine]) {
            $product = Product::create(['category_id' => $category->getKey(), 'product_name' => 'Termék', 'sku' => 'ANALYTICS-'.$category->getKey(), 'price' => '0.29']);
            Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $this->warehouse->getKey(), 'quantity' => $quantity, 'quarantined_quantity' => $quarantine]);
        }
    }

    private function data(?int $categoryId = null, ?int $warehouseId = null): array
    {
        return CategoryAnalytics::data((new CategoryStatistics)->rows($warehouseId, $this->actor), $categoryId, $warehouseId);
    }

    public function test_disjoint_slices_equal_subtree_and_global_totals_at_every_depth(): void
    {
        $all = $this->data();
        $this->assertSame([$this->root->getKey()], array_column($all['categoryBars'], 'id'));
        $root = $this->data($this->root->getKey());
        $this->assertSame([null,$this->child->getKey(),$this->sibling->getKey()], array_column($root['categoryBars'], 'id'));
        $this->assertSame([20,65,50], array_column(array_column($root['categoryBars'], 'metrics'), 'physical'));
        $this->assertSame([15,55,40], array_column(array_column($root['categoryBars'], 'metrics'), 'available'));
        $this->assertSame(135, $root['summary']['physical']);
        $this->assertSame(110, $root['summary']['available']);
        $this->assertSame('39.15', $root['summary']['stock_value']);
        $this->assertSame([0,110,25,0,0], $root['composition']['parts']);
        $this->assertSame(135, $root['composition']['total']);
        $this->assertNotSame($root['categoryBars'][1]['hint'], $root['categoryBars'][2]['hint']); // same name, distinct ID
        $this->assertSame([40,25], array_column(array_column($this->data($this->child->getKey())['categoryBars'], 'metrics'), 'physical'));
        $leaf = $this->data($this->leaf->getKey());
        $this->assertSame([null], array_column($leaf['categoryBars'], 'id'));
        $this->assertSame(25, $leaf['summary']['physical']);
        $this->assertCount(3, $leaf['breadcrumbs']);
    }

    public function test_detail_filters_do_not_change_analytics_or_hide_descendant_shortages(): void
    {
        $listing = new CategoryStatisticsListing(new Request(['category_id' => $this->root->getKey(), 'search' => 'akkus', 'stock_status' => 'low']));
        $detail = $listing->data($this->actor);
        $this->assertSame(25, $detail['summary']['physical']);
        $analytics = CategoryAnalytics::data($detail['categories'], $this->root->getKey(), null);
        $this->assertSame(135, $analytics['summary']['physical']);
        $this->assertSame('ok', $analytics['selected']->stock_status);
        $this->assertSame(2, $analytics['selected']->low_descendant_count);
        $this->assertSame(1, $detail['categories'][$this->child->getKey()]->low_descendant_count);
        $this->assertCount(2, $analytics['low']);
        $response = $this->get(route('categories.statistics', $listing->filters))->assertOk();
        $this->assertSame(135, $response->viewData('analytics')['summary']['physical']);
        $response->assertSee('Részletes kategóriaelemzés')->assertSee('2 hiányos leszármazott');
    }

    public function test_warehouse_distribution_is_exact_and_local_filter_keeps_global_minima(): void
    {
        $other = Warehouse::create(['warehouse_name' => 'Másik']);
        $product = Product::where('category_id', $this->root->getKey())->sole();
        Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $other->getKey(), 'quantity' => 100]);
        $all = $this->data($this->root->getKey());
        $this->assertSame(235, $all['summary']['physical']);
        $this->assertSame(235, array_sum(array_column(array_column($all['warehouseBars'], 'metrics'), 'physical')));
        $local = $this->data($this->root->getKey(), $this->warehouse->getKey());
        $this->assertSame(135, $local['summary']['physical']);
        $this->assertCount(1, $local['warehouseBars']);
        $this->assertSame(210, $local['selected']->global_metrics['available']);
        $this->assertCount(2, $local['low']);
        $response = $this->get(route('warehouses.statistics', ['warehouse_id' => $this->warehouse->getKey()]))->assertOk();
        $this->assertSame(['physical'=>135,'available'=>110,'stock_value'=>'39.15'], $response->viewData('inventorySummary'));
        $this->get(route('warehouses.statistics'))->assertOk()->assertSee('Terhelési kapacitás')->assertSee('Raklapférőhely')->assertSee('Statisztika PDF');
    }

    public function test_unknown_does_not_become_a_zero_or_partial_complete_chart(): void
    {
        $stock = Stock::whereHas('product', fn ($q) => $q->where('category_id', $this->leaf->getKey()))->sole();
        $bin = $this->warehouse->storageLocations()->create(['code' => 'BAD', 'name' => 'Hibás', 'kind' => 'shelf', 'max_weight_grams' => 1000]);
        $bin->placements()->create(['stock_id'=>$stock->id,'quantity'=>30,'cargo_weight_grams'=>100,'pallet_slots'=>0]);
        $data = $this->data($this->root->getKey());
        $this->assertSame(135, $data['summary']['physical']);
        $this->assertNull($data['summary']['available']);
        $this->assertSame([], $data['composition']['parts']);
        $this->assertSame('Nem állapítható meg', $data['categoryBars'][1]['display']['available']);
        foreach ($data['categoryBars'] as $bar) $this->assertFalse($bar['known']['available']);
        $this->assertTrue($data['categoryBars'][0]['known']['stock_value']);
        $this->assertNull(StockDistribution::summary(StockDistribution::warehouses())['available']);
        $this->get(route('categories.statistics'))->assertOk()->assertSee('sávok nélkül');
    }

    public function test_empty_zero_null_exact_and_legacy_cycle_are_explicit_and_finite(): void
    {
        $empty = Category::create(['category_name'=>'Üres','aggregate_min_stock'=>0]);
        $data = $this->data($empty->getKey());
        $this->assertSame(0, $data['composition']['total']);
        $this->get(route('categories.statistics',['category_id'=>$empty->getKey()]))->assertOk()->assertSee('Nincs fizikai készlet.')->assertSee('Beállított nulla minimum');
        $empty->update(['aggregate_min_stock'=>null]);
        $this->get(route('categories.statistics',['category_id'=>$empty->getKey()]))->assertOk()->assertSee('Nincs beállítva');
        $this->leaf->update(['aggregate_min_stock'=>20]);
        $this->assertSame('ok', $this->data($this->leaf->getKey())['selected']->stock_status);
        $this->root->update(['parent_id'=>$this->leaf->getKey()]);
        $data = $this->data();
        $this->assertTrue($data['hierarchyIssue']);
        $this->get(route('categories.statistics'))->assertOk()->assertSee('hibás kategóriahierarchia');
    }

    public function test_new_grouped_read_is_constant_with_more_products_and_preserves_exact_decimal_value(): void
    {
        DB::enableQueryLog(); $this->data(); $small = count(DB::getQueryLog()); DB::disableQueryLog();
        $rows = [];
        for ($i=0;$i<250;$i++) $rows[]=['category_id'=>$this->leaf->getKey(),'product_name'=>'Tömeges','sku'=>'CHART-'.$i,'price'=>'0.29'];
        DB::table('products')->insert($rows);
        $rows = Product::where('sku','like','CHART-%')->pluck('product_id')->map(fn($id)=>['product_id'=>$id,'warehouse_id'=>$this->warehouse->getKey(),'quantity'=>3])->all();
        DB::table('stocks')->insert($rows);
        DB::enableQueryLog(); DB::flushQueryLog(); $data = $this->data(); $large = count(DB::getQueryLog()); DB::disableQueryLog();
        $this->assertSame(5, $small); $this->assertSame($small, $large);
        $this->assertSame('256.65', $data['summary']['stock_value']);
        $this->assertSame('256.65', $data['warehouseBars'][0]['metrics']['stock_value']);
        DB::enableQueryLog(); DB::flushQueryLog(); $this->data(null,$this->warehouse->getKey()); $local = count(DB::getQueryLog()); DB::disableQueryLog();
        $this->assertSame(7, $local);
    }
    public function test_noncontiguous_category_ids_do_not_duplicate_descendant_stock_in_global_bars(): void
    {
        $root=Category::forceCreate(['category_id'=>1000,'category_name'=>'Később létrehozott főág']);
        $child=Category::forceCreate(['category_id'=>2000,'parent_id'=>$root->getKey(),'category_name'=>'Későbbi alkategória']);
        $product=Product::create(['category_id'=>$child->getKey(),'product_name'=>'Ritka azonosítójú áru','sku'=>'ANALYTICS-SPARSE','price'=>'0.29']);
        Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$this->warehouse->getKey(),'quantity'=>7]);
        $data=$this->data();
        $this->assertSame([$this->root->getKey(),$root->getKey()],array_column($data['categoryBars'],'id'));
        foreach (['physical','available'] as $metric) {
            $this->assertSame($data['summary'][$metric],array_sum(array_column(array_column($data['categoryBars'],'metrics'),$metric)));
        }
        $this->assertSame('41.18',$data['summary']['stock_value']);
        $this->assertSame([null,$child->getKey()],array_column($this->data($root->getKey())['categoryBars'],'id'));
    }

}
