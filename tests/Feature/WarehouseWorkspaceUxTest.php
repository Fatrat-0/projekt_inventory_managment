<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Stock, User, Warehouse};
use App\Services\{WarehouseLoadVerificationService, WarehouseStorageDesigner};
use App\Support\{ListingReturnContext, WarehouseListContext, WarehouseStockContext, WarehouseStorageContext};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WarehouseWorkspaceUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_storage_systems_and_standalone_locations_keep_independent_pages(): void
    {
        $warehouse = Warehouse::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        for ($i = 1; $i <= 16; $i++) {
            app(WarehouseStorageDesigner::class)->create($warehouse, [
                'version' => $warehouse->refresh()->floor_version, 'kind' => 'rack', 'code' => sprintf('S-%02d', $i),
                'name' => 'Lapozható állvány', 'zone' => 'A', 'width' => 1, 'height' => 1, 'rack_height' => 2,
                'x' => ($i - 1) % 8, 'y' => intdiv($i - 1, 8), 'levels' => 1, 'bins' => 1,
                'bin_weight' => 50, 'level_weight' => 50, 'system_weight' => 50,
            ]);
            $warehouse->storageLocations()->create(['code' => sprintf('L-%02d', $i), 'name' => 'Önálló polc',
                'kind' => 'shelf', 'active' => true, 'max_weight_grams' => 10000]);
        }
        $params = ['warehouse' => $warehouse, 'per_page' => 15, 'system_page' => 2, 'location_page' => 1];
        $first = $this->get(route('warehouses.locations.index', $params))->assertOk();
        $this->assertSame(['S-16'], $first->viewData('systems')->pluck('code')->all());
        $this->assertSame('L-01', $first->viewData('locations')->first()->code);
        $this->assertSame(15, $first->viewData('locations')->count());
        $second = $this->get(route('warehouses.locations.index', array_replace($params, ['system_page' => 1, 'location_page' => 2])))->assertOk();
        $this->assertSame(15, $second->viewData('systems')->count());
        $this->assertSame(['L-16'], $second->viewData('locations')->pluck('code')->all());
        $this->assertSame(1, $second->viewData('systems')->currentPage());
        $this->assertSame(2, $second->viewData('locations')->currentPage());
    }

    public function test_storage_return_context_restores_both_pagers_and_is_scoped_to_its_warehouse(): void
    {
        $warehouse = Warehouse::factory()->create();
        $other = Warehouse::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $filters = ['search' => 'Állvány', 'sort_by' => 'name', 'sort_dir' => 'desc',
            'then_by' => 'code', 'then_dir' => 'asc', 'per_page' => 15, 'system_page' => 2, 'location_page' => 3];
        $response = $this->get(route('warehouses.locations.index', ['warehouse' => $warehouse] + $filters))->assertOk();
        $token = $response->viewData('storageContext');
        $restored = WarehouseStorageContext::url($warehouse, $token);
        parse_str(parse_url($restored, PHP_URL_QUERY), $query);
        foreach ($filters as $key => $value) $this->assertSame((string) $value, $query[$key]);
        $this->assertSame(route('warehouses.locations.index', $other), WarehouseStorageContext::url($other, $token));
        foreach (['broken', ['invalid'], ListingReturnContext::encode('stock.index', $filters)] as $invalid) {
            $this->assertSame(route('warehouses.locations.index', $warehouse), WarehouseStorageContext::url($warehouse, $invalid));
        }
        $again = $this->get(route('warehouses.locations.index', ['warehouse' => $warehouse, 'storage_context' => $token] + $filters))->assertOk();
        $this->assertSame(WarehouseStorageContext::url($warehouse, $token),
            WarehouseStorageContext::url($warehouse, $again->viewData('storageContext')));
        $this->assertLessThan(4096, strlen($again->viewData('storageContext')));
    }

    public function test_long_nested_list_searches_keep_separate_bounded_return_tokens(): void
    {
        $warehouse = Warehouse::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $outer = ['context' => WarehouseListContext::encode(['search' => str_repeat('Á', 200)]),
            'detail_context' => WarehouseStockContext::encode(['search' => str_repeat('Ő', 200)])];
        $response = $this->get(route('warehouses.locations.index', ['warehouse' => $warehouse, 'search' => str_repeat('Ű', 100)] + $outer))->assertOk();
        $token = $response->viewData('storageContext');
        $this->assertLessThan(4096, strlen($token));
        parse_str(parse_url(WarehouseStorageContext::url($warehouse, $token, $outer), PHP_URL_QUERY), $query);
        $this->assertSame(str_repeat('Ű', 100), $query['search']);
        foreach ($outer as $key => $value) $this->assertSame($value, $query[$key]);
    }

    public function test_rack_bin_and_plan_share_the_return_context_and_keep_worker_controls_read_only(): void
    {
        $warehouse = Warehouse::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $created = app(WarehouseStorageDesigner::class)->create($warehouse, [
            'version' => $warehouse->refresh()->floor_version, 'kind' => 'rack', 'code' => 'A-01',
            'name' => 'Műhelyállvány', 'zone' => 'Műhely', 'width' => 2, 'height' => 2, 'rack_height' => 2,
            'x' => 0, 'y' => 0, 'levels' => 3, 'bins' => 4, 'bin_weight' => 50, 'level_weight' => 120, 'system_weight' => 250,
        ]);
        $system = $warehouse->storageSystems()->findOrFail($created['id']);
        $bin = $system->locations()->firstOrFail();
        $filters = ['search' => 'A-01', 'sort_by' => 'name', 'sort_dir' => 'desc', 'per_page' => 15];
        $token = $this->get(route('warehouses.locations.index', ['warehouse' => $warehouse] + $filters))->assertOk()->viewData('storageContext');
        $params = ['warehouse' => $warehouse, 'storage_context' => $token];
        $back = WarehouseStorageContext::url($warehouse, $token);
        $rack = route('warehouses.storage-systems.show', $params + ['system' => $system->id, 'bin' => $bin->id]).'#rack-bin';
        $this->get(route('warehouses.locations.show', $params + ['warehouseLocation' => $bin]))->assertOk()
            ->assertSee($back)->assertSee($rack)->assertSee('Zóna: Műhely')->assertSee('1. szint');
        $this->get(route('warehouses.storage-systems.show', $params + ['system' => $system->id]))->assertOk()->assertSee($back);
        $plan = $this->get(route('warehouses.floor-plan.show', $params))->assertOk()->assertSee($back)->viewData('plan');
        $this->assertStringContainsString('storage_context=', $plan['systems']->sole()['frontUrl']);
        $fragment = $this->get(route('warehouses.storage-systems.capacity', $params + ['system' => $system->id]))->assertOk();
        $fragment->assertSee(route('warehouses.locations.show', $params + ['warehouseLocation' => $bin]));

        $worker = User::factory()->create(['role' => 'worker']);
        $worker->addWarehouseMembership($warehouse->getKey(), ['dispatch_operator']);
        $this->actingAs($worker)->get(route('warehouses.locations.show', $params + ['warehouseLocation' => $bin]))
            ->assertOk()->assertSee($rack)->assertDontSee('Tárhely szerkesztése')->assertDontSee('PDF-leltárív');
        $this->get(route('warehouses.storage-systems.show', $params + ['system' => $system->id]))->assertOk()->assertDontSee('Rekesz szerkesztése');
        $foreign = Warehouse::factory()->create();
        $this->get(route('warehouses.relocations.create', $foreign))->assertForbidden();
        $this->actingAs($admin)->get(route('warehouses.locations.show', [$foreign, $bin]))->assertNotFound();
    }

    public function test_collapsed_standalone_location_displays_critical_hold_and_zero_usable_capacity(): void
    {
        $warehouse = Warehouse::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        Category::factory()->create();
        $product = Product::factory()->create();
        $location = $warehouse->storageLocations()->create(['code' => 'SZ-01', 'name' => 'Önálló polc',
            'kind' => 'shelf', 'active' => true, 'max_weight_grams' => 14000]);
        $stock = Stock::create(['warehouse_id' => $warehouse->getKey(), 'product_id' => $product->getKey(), 'quantity' => 6]);
        $row = $location->placements()->create(['stock_id' => $stock->id, 'quantity' => 6, 'cargo_weight_grams' => 10000,
            'pallet_slots' => 0, 'load_requires_verification' => true]);
        $data = app(WarehouseLoadVerificationService::class)->show($admin, $warehouse, $row->id);
        $this->postJson(route('warehouse-load-verifications.store', [$warehouse, $row->id]), [
            'revision' => $data['placement']['revision'], 'cargo_weight_kg' => 15, 'pallet_slots' => 0,
            'measurement_confirmed' => true, 'operation_key' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonPath('discrepancy_open', true);
        $response = $this->get(route('warehouses.locations.index', $warehouse))->assertOk()
            ->assertSee('Kritikus terhelési eltérés')->assertSee('További elhelyezésre nem használható');
        $this->assertSame(0, $response->viewData('availability')[$location->id]['weight']);
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<summary[^>]*>.*?Önálló polc.*?Kritikus terhelési eltérés.*?<\/summary>/s', $html);
        $this->assertSame(6, $stock->fresh()->quantity);

        // A changed placement makes the earlier measurement stale; it remains blocked, but is no longer critical.
        $row->update(['quantity' => 5]);
        $this->get(route('warehouses.locations.index', $warehouse))->assertOk()
            ->assertSee('Terhelési korlátozás')->assertDontSee('Kritikus terhelési eltérés');
        $current = app(WarehouseLoadVerificationService::class)->show($admin, $warehouse, $row->id);
        $this->postJson(route('warehouse-load-verifications.store', [$warehouse, $row->id]), [
            'revision' => $current['placement']['revision'], 'cargo_weight_kg' => 5, 'pallet_slots' => 0,
            'measurement_confirmed' => true, 'operation_key' => (string) Str::uuid(),
        ])->assertCreated();
        $this->get(route('warehouses.locations.index', $warehouse))->assertOk()
            ->assertSee('Van szabad kapacitás')->assertDontSee('Terhelési korlátozás')->assertDontSee('Kritikus terhelési eltérés');
    }
}
