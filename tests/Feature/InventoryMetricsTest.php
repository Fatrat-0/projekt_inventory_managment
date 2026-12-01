<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Stock, User, Warehouse, WarehousePlacement};
use App\Queries\{DashboardOverview, InventoryMetrics, ProductListing, StockListing, WarehouseListing, WarehouseStatistics};
use App\Services\{InventoryService, WarehouseStockAvailability};
use App\Support\{StockValue, WarehouseStatisticsReport};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryMetricsTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(int $quantity = 100): array
    {
        $this->actingAs($actor = User::factory()->create(['role' => 'admin']));
        $category = Category::create(['category_name' => 'Mutatók', 'default_item_min_stock' => 50]);
        $product = Product::create(['product_name' => 'Metrikus termék', 'sku' => 'METRIC', 'price' => '0.29', 'category_id' => $category->getKey()]);
        $warehouse = Warehouse::create(['warehouse_name' => 'Mutató raktár']);
        $stock = Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => $quantity, 'min_quantity' => 50]);
        return [$product, $warehouse, $stock, $actor];
    }

    public function test_empty_and_zero_are_known_zeros_without_creating_stock_rows(): void
    {
        $totals = InventoryMetrics::networkTotals();
        foreach (['physical', 'available', 'direct', 'assigned', 'pending', 'transit_quantity', 'network_quantity'] as $field) $this->assertSame(0, (int) $totals->$field);
        [$product] = $this->fixture(0);
        $this->assertSame(0, (int) InventoryMetrics::products()->findOrFail($product->getKey())->total_available);
        $this->assertDatabaseCount('stocks', 1);
    }

    public function test_physical_placement_and_availability_dimensions_are_distinct_and_match_every_consumer(): void
    {
        [$product, $warehouse, $stock] = $this->fixture();
        $stock->update(['quarantined_quantity' => 10]);
        foreach ([['A', true, 30], ['B', false, 20]] as [$code, $active, $quantity]) {
            $bin = $warehouse->storageLocations()->create(['code' => $code, 'name' => $code, 'kind' => 'shelf', 'active' => $active, 'max_weight_grams' => 100000]);
            $bin->placements()->create(['stock_id' => $stock->id, 'quantity' => $quantity, 'cargo_weight_grams' => 1000, 'pallet_slots' => 0]);
        }
        $expected = app(WarehouseStockAvailability::class)->snapshot($warehouse->getKey(), $product->getKey());
        $totals = InventoryMetrics::totals(InventoryMetrics::stockRows())->first();
        $this->assertSame([100, 50, 40, 70, 40], array_map('intval', [$totals->physical, $totals->assigned, $totals->loose, $totals->available, $totals->direct]));
        $this->assertSame($expected['pickable_quantity'], (int) $totals->available);
        $this->assertSame(70, (int) (new ProductListing(new Request))->query()->sole()->total_available);
        $this->assertSame(70, (int) (new WarehouseListing(new Request))->query()->sole()->total_available);
        $this->assertSame(70, $this->get('/dashboard')->assertOk()->viewData('stockSummary')['available']);
        $this->assertSame(70, (int) $this->get(route('products.show', $product))->assertOk()->viewData('product')->total_available);
        $this->assertSame(70, (int) $this->get(route('warehouses.show', $warehouse))->assertOk()->viewData('stockTotals')->total_available);
        $report = new WarehouseStatisticsReport(WarehouseStatistics::reportRows(null), false);
        $this->assertSame([50, 40, 10], $report->charts['stock']['parts']); // Inactive placement remains physical stock.
        $this->assertSame(100, $report->charts['stock']['total']);
    }

    public function test_unknown_availability_propagates_without_losing_known_physical_quantity(): void
    {
        [$product, $warehouse, $stock] = $this->fixture(10);
        $bin = $warehouse->storageLocations()->create(['code' => 'BAD', 'name' => 'Eltérő', 'kind' => 'shelf', 'max_weight_grams' => 10000]);
        WarehousePlacement::create(['warehouse_location_id' => $bin->id, 'stock_id' => $stock->id, 'quantity' => 11, 'cargo_weight_grams' => 1000, 'pallet_slots' => 0]);
        $totals = InventoryMetrics::networkTotals();
        $this->assertSame(10, (int) $totals->physical);
        $this->assertNull($totals->available);
        $this->assertNull($totals->direct);
        $this->assertSame(1, (int) $totals->unknown_count);
        $this->get('/dashboard')->assertOk()->assertSee('Nem állapítható meg');
        $this->get('/products')->assertOk()->assertSee('Nem állapítható meg');
        $this->get('/stock')->assertOk()->assertSee('Nem állapítható meg');
        $this->get(route('products.show', $product))->assertOk()->assertSee('Nem állapítható meg');
        $this->assertCount(0, DashboardOverview::productAlerts()->get());
        $this->assertCount(0, (new ProductListing(new Request(['stock_status' => 'out'])))->query()->get());
    }

    public function test_pending_manual_receipt_is_physical_but_neither_loose_usable_nor_transit_stock(): void
    {
        [$product, $warehouse, , $actor] = $this->fixture();
        app(InventoryService::class)->receiveManual(['product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'user_id' => $actor->id, 'type' => 'in', 'quantity' => 7], (string) \Illuminate\Support\Str::uuid());
        $totals = InventoryMetrics::networkTotals();
        $this->assertSame([107, 7, 100, 0], array_map('intval', [$totals->physical, $totals->pending, $totals->available, $totals->transit_quantity]));
        $report = new WarehouseStatisticsReport(WarehouseStatistics::reportRows(null), false);
        $this->assertSame([0, 100, 0, 7], $report->charts['stock']['parts']);
    }

    public function test_legacy_transfer_completion_and_cancellation_preserve_network_quantity(): void
    {
        [$product, $warehouse, , $actor] = $this->fixture();
        $target = Warehouse::create(['warehouse_name' => 'Cél']);
        $service = app(InventoryService::class);
        foreach ([true, false] as $complete) {
            $transfer = $service->startTransfer(['product_id' => $product->getKey(), 'from_warehouse_id' => $warehouse->getKey(), 'to_warehouse_id' => $target->getKey(), 'quantity' => 10, 'user_id' => $actor->id]);
            $this->assertSame(100, (int) InventoryMetrics::networkTotals()->network_quantity);
            $this->assertSame(10, (int) InventoryMetrics::networkTotals()->transit_quantity);
            $service->finalizeTransfer($transfer, $complete);
            $this->assertSame(100, (int) InventoryMetrics::networkTotals()->physical);
            $this->assertSame(0, (int) InventoryMetrics::networkTotals()->transit_quantity);
        }
        $outsider = User::factory()->create(['role' => 'worker']);
        $transfer = $service->startTransfer(['product_id' => $product->getKey(), 'from_warehouse_id' => $warehouse->getKey(), 'to_warehouse_id' => $target->getKey(), 'quantity' => 5, 'user_id' => $actor->id]);
        $this->assertSame(0, InventoryMetrics::transitRows($outsider)->count());
        $outsider->addWarehouseMembership($target->getKey(), ['requester', 'receiving_operator']);
        $this->assertSame(5, (int) InventoryMetrics::transitRows($outsider)->sum('quantity'));
    }

    public function test_minima_preserve_immediate_category_inheritance_zero_null_and_exact_boundary(): void
    {
        [$product, , $stock] = $this->fixture(50);
        $parent = $product->category;
        $child = Category::create(['category_name' => 'Gyermek', 'parent_id' => $parent->getKey()]);
        $product->update(['category_id' => $child->getKey()]);
        $this->assertNull(InventoryMetrics::products()->sole()->minimum_quantity); // No implicit ancestor fallback.
        $this->assertSame(0, DashboardOverview::productAlerts()->count());
        $child->update(['default_item_min_stock' => 50]);
        $this->assertSame(0, DashboardOverview::productAlerts()->count());
        $stock->update(['quantity' => 49]);
        $this->assertSame(1, DashboardOverview::productAlerts()->count());
        $this->assertSame(1, (int) (new StockListing(new Request))->summary()->low_count);
        $product->update(['min_stock_override' => 0]);
        $this->assertSame(0, DashboardOverview::productAlerts()->count());
    }

    public function test_filtered_summary_covers_all_pages_and_queries_do_not_grow_per_stock(): void
    {
        [$product, $warehouse, $stock] = $this->fixture(12);
        DB::enableQueryLog();
        (new ProductListing(new Request))->query()->get();
        $small = count(DB::getQueryLog()); DB::flushQueryLog();
        foreach (range(1, 12) as $n) {
            $other = $product->replicate(); $other->sku = 'METRIC-'.$n; $other->save();
            Stock::create(['product_id' => $other->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => $n]);
        }
        DB::flushQueryLog(); (new ProductListing(new Request))->query()->get();
        $this->assertSame($small, count(DB::getQueryLog())); DB::disableQueryLog();
        $listing = new StockListing(new Request(['search' => 'Metrikus', 'per_page' => 10]));
        $this->assertSame(90, (int) $listing->summary()->physical);
        $this->assertCount(10, $listing->query()->paginate(10)->items());
        $this->assertSame(13, (int) $listing->summary()->rows_count);
    }

    public function test_stock_value_uses_current_decimal_price_and_includes_quarantine(): void
    {
        [$product, , $stock] = $this->fixture(3);
        $stock->update(['quarantined_quantity' => 1]);
        $product = InventoryMetrics::products()->sole();
        $this->assertSame('0.87', $product->physical_stock_value);
        $this->assertSame('0,87', StockValue::format($product->physical_stock_value));
        $this->assertSame('214748364678525163.53', StockValue::amount('99999999.99', 2147483647));
        $this->get('/products')->assertOk()->assertSee('0,87 Ft');
        $this->assertSame('1.16', StockValue::add('0.87', '0.29'));
    }

    public function test_replenishment_rechecks_reserved_target_using_the_same_pickable_minimum_basis(): void
    {
        [$product, $source, , $actor] = $this->fixture();
        $target = Warehouse::create(['warehouse_name' => 'Utánpótlás cél']);
        $stock = Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $target->getKey(), 'quantity' => 10, 'min_quantity' => 20]);
        $intents = app(\App\Services\TransferIntentService::class);
        $key = fn () => (string) \Illuminate\Support\Str::uuid();
        $created = $intents->create($actor, ['operation_key' => $key(), 'product_id' => $product->getKey(), 'from_warehouse_id' => $target->getKey(), 'to_warehouse_id' => $source->getKey(), 'quantity' => 3]);
        $intent = \App\Models\TransferIntent::findOrFail($created['intent']['id']);
        $intents->approve($actor, $intent, ['operation_key' => $key(), 'version' => $intent->version]);
        app(\App\Services\TransferStockReservationService::class)->reserve($actor, $intent, ['operation_key' => $key(), 'version' => $intent->refresh()->version]);
        $row = \App\Queries\ReplenishmentSuggestions::query()->where('needs.id', $stock->id)->sole();
        $this->assertSame(7, (int) $row->available);
        $this->assertSame(13, (int) $row->shortage);
        app(InventoryService::class)->startTransfer(['product_id' => $product->getKey(), 'from_warehouse_id' => $source->getKey(), 'to_warehouse_id' => $target->getKey(), 'quantity' => 13, 'user_id' => $actor->id, 'replenishment_stock_id' => $stock->id], $key());
        $this->assertSame(0, \App\Queries\ReplenishmentSuggestions::query()->where('needs.id', $stock->id)->count());
        $this->assertSame(10, $stock->fresh()->quantity);
    }

    public function test_returns_release_scrap_replay_and_rollback_change_only_their_actual_balances(): void
    {
        [$product, $warehouse, , $actor] = $this->fixture();
        $service = app(InventoryService::class);
        $identity = ['product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'user_id' => $actor->id];
        $key = (string) \Illuminate\Support\Str::uuid();
        $issue = $service->recordMovement($identity + ['type' => 'out', 'quantity' => 9], $key);
        $service->recordMovement($identity + ['type' => 'out', 'quantity' => 9], $key);
        $this->assertSame(91, (int) InventoryMetrics::networkTotals()->physical);
        $return = $service->recordReturn($issue, ['user_id' => $actor->id, 'quantity' => 4, 'return_reason' => 'Minősítési próba']);
        $totals = InventoryMetrics::networkTotals();
        $this->assertSame([95, 4, 91], array_map('intval', [$totals->physical, $totals->quarantined, $totals->available]));
        $service->processReturnQuality($return, ['user_id' => $actor->id, 'action' => 'release', 'quantity' => 1, 'reason' => 'Megfelelő']);
        $scrap = ['user_id' => $actor->id, 'action' => 'scrap', 'quantity' => 1, 'reason' => 'Sérült'];
        $key = (string) \Illuminate\Support\Str::uuid();
        $service->processReturnQuality($return, $scrap, $key);
        $service->processReturnQuality($return, $scrap, $key);
        try {
            DB::transaction(function () use ($service, $identity) {
                $service->recordMovement($identity + ['type' => 'in', 'quantity' => 3]);
                throw new \RuntimeException('Metrikateszt visszagörgetése');
            });
        } catch (\RuntimeException $error) {
            $this->assertSame('Metrikateszt visszagörgetése', $error->getMessage());
        }
        $totals = InventoryMetrics::networkTotals();
        $this->assertSame([94, 2, 92], array_map('intval', [$totals->physical, $totals->quarantined, $totals->available]));
        $this->assertDatabaseCount('inventory_movements', 3);
    }

    public function test_stock_value_sort_preserves_one_cent_differences_at_large_supported_balances(): void
    {
        [$higher, $warehouse, $stock] = $this->fixture(1999999997);
        $higher->update(['price' => '9999999.98']);
        $lower = $higher->replicate(); $lower->sku = 'METRIC-LOWER'; $lower->price = '9999999.99'; $lower->save();
        Stock::create(['product_id' => $lower->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => 1999999995]);
        $ascending = (new ProductListing(new Request(['sort_by' => 'stock_value', 'sort_dir' => 'asc'])))->query()->get();
        $this->assertSame([$lower->getKey(), $higher->getKey()], $ascending->modelKeys());
        $this->assertSame('0.01', (string) \Brick\Math\BigDecimal::of($ascending[1]->physical_stock_value)->minus($ascending[0]->physical_stock_value)->toScale(2));
        $descending = (new ProductListing(new Request(['sort_by' => 'stock_value', 'sort_dir' => 'desc'])))->query()->get();
        $this->assertSame(array_reverse($ascending->modelKeys()), $descending->modelKeys());
    }
}
