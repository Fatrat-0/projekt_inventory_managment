<?php

namespace Tests\Feature;

use App\Models\{Category, Partner, Product, Stock, User, Vehicle, Warehouse};
use App\Support\ListingReturnContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterListUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_suggestions_are_bounded_and_use_the_applied_filters_and_hungarian_search(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $root = Category::create(['category_name' => 'Árvíztűrő']);
        $branch = Category::create(['category_name' => 'Tartozék', 'parent_id' => $root->getKey()]);
        $other = Category::create(['category_name' => 'Más kategória']);
        $warehouse = Warehouse::factory()->create(['warehouse_name' => 'Őrségi raktár', 'location' => 'Győr']);
        foreach (range(1, 11) as $number) {
            $product = Product::factory()->create(['category_id' => $number < 11 ? $branch->getKey() : $other->getKey(),
                'product_name' => 'Őrlő '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)]);
            Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => 1]);
        }
        $params = ['suggestions' => 1, 'search' => 'orlo tartozek', 'category_id' => $root->getKey(), 'warehouse_id' => $warehouse->getKey(), 'page' => 10];
        $this->getJson(route('products.index', $params))->assertUnauthorized();
        $this->actingAs($admin)->getJson(route('products.index', $params))->assertOk()
            ->assertJsonCount(8, 'items')->assertJsonPath('has_more', true)
            ->assertJsonPath('items.0.name', 'Őrlő 01')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson(route('products.index', array_replace($params, ['search' => '%'])))->assertJsonCount(0, 'items');
        $this->getJson(route('products.index', array_replace($params, ['search' => str_repeat('a', 201)])))->assertUnprocessable();
        $this->getJson(route('warehouses.index', ['suggestions' => 1, 'search' => 'orsegi gyor', 'stock' => 'empty']))->assertJsonCount(0, 'items');
        $this->getJson(route('categories.index', ['suggestions' => 1, 'search' => 'arvizturo', 'type' => 'child']))
            ->assertJsonPath('items.0.name', 'Tartozék');
        $this->get(route('categories.index', ['category_id' => $branch->getKey(), 'sort_by' => 'children_count']))->assertOk()
            ->assertSee('Árvíztűrő / Tartozék');
    }

    public function test_partner_contacts_are_omitted_from_unrelated_html_and_suggestions_follow_partner_status(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'worker']));
        $partner = Partner::create(['name' => 'Első rejtett tesztpartner', 'type' => 'supplier', 'email' => 'first@example.test']);
        $archived = Partner::create(['name' => 'Második rejtett tesztpartner', 'type' => 'supplier', 'email' => 'archived@example.test']);
        $archived->forceFill(['archived_at' => now()])->save();
        $this->get(route('partners.index', ['search' => 'egészen más']))->assertOk()->assertDontSee($partner->email)->assertDontSee($archived->email);
        $params = ['suggestions' => 1, 'search' => 'rejtett', 'type' => 'supplier'];
        $this->getJson(route('partners.index', $params))->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.value', (string) $partner->id);
        $this->getJson(route('partners.index', $params + ['status' => 'archived']))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.value', (string) $archived->id);
    }

    public function test_registry_sorts_before_paging_and_keeps_inactive_vehicles_out_of_operator_responses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $worker = User::factory()->create(['role' => 'worker']);
        $worker->addWarehouseMembership(Warehouse::factory()->create()->getKey(), ['dispatch_operator']);
        foreach (range(1, 17) as $number) {
            Vehicle::create(['name' => sprintf('Őrségi jármű %02d', $number), 'payload_capacity_grams' => $number === 17 ? null : 10, 'active' => $number !== 16]);
        }
        $params = ['registry' => 1, 'status' => 'all', 'sort_by' => 'payload_capacity_grams', 'search' => 'orsegi jarmu'];
        $url = route('shipment-plans.vehicles.index', $params + ['sort_dir' => 'desc', 'page' => 2]);
        $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonPath('total', 17)->assertJsonPath('from', 16)
            ->assertJsonPath('data.0.name', 'Őrségi jármű 16')->assertJsonPath('data.1.payload_capacity_grams', null);
        $this->actingAs($worker)->getJson($url)->assertOk()->assertJsonPath('total', 16)->assertJsonCount(1, 'data')->assertJsonPath('data.0.active', true);
        $this->getJson(route('shipment-plans.vehicles.index', array_replace($params, ['sort_by' => ['active']])))->assertUnprocessable();
        $this->getJson(route('shipment-plans.vehicles.index', $params + ['page' => 100]))->assertOk()->assertJsonPath('current_page', 2);
    }

    public function test_list_return_context_is_route_bound_and_excess_pages_are_corrected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $product = Product::factory()->create(['category_id' => Category::create(['category_name' => 'Próba'])->getKey()]);
        $filters = ['search' => $product->sku, 'sort_by' => 'price', 'then_by' => 'sku', 'per_page' => 25];
        $token = $this->get(route('products.index', $filters))->assertOk()->viewData('context');
        $this->get(route('products.show', ['product' => $product, 'context' => $token]))->assertOk()
            ->assertSee(ListingReturnContext::url('products.index', $token));
        $this->assertSame(route('users.index'), ListingReturnContext::url('users.index', $token));
        $this->get(route('products.index', $filters + ['page' => 900]))->assertRedirect();
        $this->followRedirects($this->get(route('users.index', ['state' => 'active', 'page' => 900])))->assertOk()
            ->assertViewHas('users', fn ($users) => $users->currentPage() === 1);
    }

    public function test_master_secondary_sort_is_numeric_stable_and_applied_before_pagination(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach ([2, 10, 4, 4, 1] as $index => $minimum) {
            Category::create(['category_name' => 'Polcrendezés '.($index + 1), 'aggregate_min_stock' => 20,
                'default_item_min_stock' => $minimum]);
        }
        Category::create(['category_name' => 'Polcrendezés nincs', 'aggregate_min_stock' => 20]);
        $route = route('categories.index', ['search' => 'Polcrendezés', 'sort_by' => 'aggregate_min_stock', 'sort_dir' => 'asc',
            'then_by' => 'default_item_min_stock', 'then_dir' => 'desc', 'per_page' => 15]);
        $this->get($route)->assertOk()->assertViewHas('categories', fn ($page) => $page->getCollection()->pluck('category_name')->all()
            === ['Polcrendezés 2', 'Polcrendezés 3', 'Polcrendezés 4', 'Polcrendezés 1', 'Polcrendezés 5', 'Polcrendezés nincs']);
        $this->getJson(route('categories.index', ['then_by' => 'deleted_at']))->assertUnprocessable()->assertJsonValidationErrors('then_by');
    }

    public function test_user_search_suggestions_require_the_same_administrator_access_as_the_list(): void
    {
        $admin = User::factory()->create(['name' => 'Adminisztrációs próba', 'email' => 'staging@example.test', 'role' => 'admin']);
        $worker = User::factory()->create(['role' => 'worker']);
        $url = route('users.index', ['suggestions' => 1, 'search' => 'staging']);
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($worker)->getJson($url)->assertForbidden();
        $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', $admin->name)->assertHeader('Cache-Control', 'no-store, private');
    }
}
