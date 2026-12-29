<?php

namespace Tests\Feature;

use App\Models\{Category, InventoryMovement, Product, Stock, User, Warehouse};
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MovementListingTest extends TestCase
{
    use RefreshDatabase;
    private Product $product;
    private Warehouse $warehouse;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'worker', 'name' => 'Alpha']);
        $this->actingAs($this->user);
        $category = Category::create(['category_name' => 'Teszt']);
        $this->product = Product::create(['category_id' => $category->category_id, 'product_name' => 'Alpha csavar', 'sku' => 'ABC-01', 'price' => 100]);
        $this->warehouse = Warehouse::create(['warehouse_name' => 'Alpha', 'location' => 'A']);
        $this->user->addWarehouseMembership($this->warehouse->getKey(), ['receiving_operator']);
    }

    private function movement(array $data = [], string $date = '2026-04-10 12:00:00'): InventoryMovement
    {
        $movement = InventoryMovement::create(array_merge([
            'product_id' => $this->product->product_id, 'warehouse_id' => $this->warehouse->warehouse_id,
            'user_id' => $this->user->id, 'type' => 'in', 'quantity' => 5, 'reference' => 'BEV-100',
        ], $data));
        $movement->forceFill(['created_at' => $date])->save();
        return $movement;
    }

    public function test_combined_filters_and_pdf_return_the_same_ordered_records(): void
    {
        $wanted = $this->movement(['reference' => 'DOC_100%']);
        $this->movement(['type' => 'out', 'reference' => 'DOC_100%']);
        $this->movement(['reference' => 'DOCX1000']);
        $this->movement(['reference' => 'DOC_100%'], '2026-04-11 00:00:00');
        $params = ['search' => 'Alpha ABC DOC_100%', 'type' => 'in', 'product_id' => $this->product->product_id,
            'warehouse_id' => $this->warehouse->warehouse_id, 'user_id' => $this->user->id,
            'date_from' => '2026-04-10', 'date_to' => '2026-04-10', 'sort_by' => 'quantity', 'sort_dir' => 'asc'];
        $response = $this->get(route('movements.index', $params))->assertOk();
        $this->assertSame([$wanted->id], $response->viewData('movements')->pluck('id')->all());
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $view === 'pdf.movements'
            && $data['movements']->pluck('id')->all() === [$wanted->id] && count($data['filterInfo']) === 7)->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->with('a4', 'portrait')->andReturnSelf();
        Pdf::shouldReceive('download')->once()->andReturn(response('pdf'));
        $this->get(route('export.movements', $params))->assertOk();
    }

    public function test_date_range_includes_entire_last_day_but_not_the_next_day(): void
    {
        $this->movement([], '2026-04-09 21:59:59');
        $first = $this->movement([], '2026-04-09 22:00:00');
        $last = $this->movement([], '2026-04-10 21:59:59');
        $this->movement([], '2026-04-10 22:00:00');
        $response = $this->get(route('movements.index', ['date_from' => '2026-04-10', 'date_to' => '2026-04-10', 'sort_dir' => 'asc']))->assertOk();
        $this->assertSame([$first->id, $last->id], $response->viewData('movements')->pluck('id')->all());
    }

    public function test_summary_covers_all_filtered_pages_and_pdf_ignores_pagination(): void
    {
        for ($i = 0; $i < 12; $i++) $this->movement();
        $this->movement(['type' => 'out', 'quantity' => 9]);
        $response = $this->get(route('movements.index', ['type' => 'in', 'page' => 2, 'per_page' => 10]))->assertOk();
        $this->assertCount(2, $response->viewData('movements'));
        $this->assertSame(60, $response->viewData('totalIn'));
        $this->assertSame(0, $response->viewData('totalOut'));
        $this->assertStringContainsString('type=in', $response->viewData('movements')->url(1));
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $data['movements']->count() === 12)->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->andReturnSelf();
        Pdf::shouldReceive('download')->once()->andReturn(response('pdf'));
        $this->get(route('export.movements', ['type' => 'in', 'page' => 2, 'per_page' => 10]))->assertOk();
    }

    public static function sorting(): array
    {
        $cases = [];
        foreach (['created_at', 'quantity', 'type', 'product_name', 'warehouse_name', 'user_name'] as $field) {
            foreach (['asc', 'desc'] as $dir) $cases[$field.' '.$dir] = [$field, $dir];
        }
        return $cases;
    }

    #[DataProvider('sorting')]
    public function test_each_sort_field_in_both_directions(string $field, string $dir): void
    {
        $otherProduct = Product::create(['category_id' => $this->product->category_id, 'product_name' => 'Zeta', 'sku' => 'Z', 'price' => 100]);
        $otherWarehouse = Warehouse::create(['warehouse_name' => 'Zeta', 'location' => 'Z']);
        $this->user->addWarehouseMembership($otherWarehouse->getKey(), ['requester']);
        $otherUser = User::factory()->create(['name' => 'Zeta']);
        $high = $this->movement(['quantity' => 20, 'type' => 'out', 'product_id' => $otherProduct->product_id, 'warehouse_id' => $otherWarehouse->warehouse_id, 'user_id' => $otherUser->id], '2026-05-01 12:00:00');
        $low = $this->movement();
        $response = $this->get(route('movements.index', ['sort_by' => $field, 'sort_dir' => $dir]))->assertOk();
        $this->assertSame($dir === 'asc' ? [$low->id, $high->id] : [$high->id, $low->id], $response->viewData('movements')->pluck('id')->all());
        $this->assertSame([], $response->viewData('filterLabels'));
    }

    public static function invalidFilters(): array
    {
        return [['per_page', 0], ['sort_by', 'invalid'], ['sort_dir', 'bad'], ['type', 'bad'], ['search', ['bad']],
            ['warehouse_id', 99999], ['product_id', 99999], ['user_id', 99999], ['date_from', '2026-02-30'], ['page', -1]];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_are_rejected_by_list_and_export(string $key, mixed $value): void
    {
        foreach (['movements.index', 'export.movements'] as $route) {
            $response=$this->getJson(route($route, [$key => $value]));
            if($key==='warehouse_id') $response->assertNotFound(); else $response->assertUnprocessable()->assertJsonValidationErrors($key);
        }
    }

    public function test_reverse_date_range_and_invalid_pdf_orientation_are_rejected(): void
    {
        foreach (['movements.index', 'export.movements'] as $route) {
            $this->getJson(route($route, ['date_from' => '2026-04-11', 'date_to' => '2026-04-10']))->assertUnprocessable()->assertJsonValidationErrors('date_to');
        }
        $this->getJson(route('export.movements', ['orientation' => 'bad']))->assertUnprocessable()->assertJsonValidationErrors('orientation');
    }

    public function test_stock_lookup_is_read_only_and_missing_stock_means_zero(): void
    {
        $params = ['product_id' => $this->product->product_id, 'warehouse_id' => $this->warehouse->warehouse_id];
        $this->getJson(route('movements.stock', $params))->assertOk()->assertExactJson(['quantity' => 0, 'physical_quantity' => 0, 'quarantined_quantity' => 0]);
        $this->assertDatabaseCount('stocks', 0);
        Stock::create($params + ['quantity' => 17]);
        $response = $this->getJson(route('movements.stock', $params))->assertOk()->assertExactJson(['quantity' => 17, 'physical_quantity' => 17, 'quarantined_quantity' => 0]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->getJson(route('movements.stock', ['product_id' => 99999]))->assertUnprocessable();
    }

    public function test_guest_and_invalid_role_cannot_read_stock_or_list(): void
    {
        auth()->logout();
        foreach (['movements.index', 'movements.stock'] as $route) $this->getJson(route($route))->assertUnauthorized();
        $this->user->role = 'invalid';
        $this->actingAs($this->user);
        foreach (['movements.index', 'movements.stock'] as $route) $this->getJson(route($route))->assertForbidden();
    }

    public function test_empty_list_has_footer_and_form_requires_master_data(): void
    {
        $this->get(route('movements.index'))->assertOk()->assertSee('0–0 / 0 találat')->assertSee('Nincs a feltételeknek megfelelő');
        $this->product->delete();
        $this->get(route('movements.create'))->assertOk()->assertSee('legalább egy termék és egy raktár szükséges')->assertDontSee('action="'.route('movements.store').'"', false);
    }

    public function test_reference_is_saved_and_escaped_in_list(): void
    {
        $reference = '<script>alert(1)</script>';
        $this->post(route('movements.store'), ['request_key' => (string) \Illuminate\Support\Str::uuid(), 'product_id' => $this->product->product_id, 'warehouse_id' => $this->warehouse->warehouse_id, 'type' => 'in', 'quantity' => 1, 'reference' => $reference])->assertRedirect();
        $this->assertDatabaseHas('inventory_movements', ['reference' => $reference]);
        $this->get(route('movements.index'))->assertOk()->assertSee($reference)->assertDontSee($reference, false);
    }

    public function test_cancel_and_save_preserve_the_list_context(): void
    {
        $params = ['search' => 'Alpha', 'type' => 'in', 'sort_by' => 'quantity', 'sort_dir' => 'asc', 'per_page' => 25, 'page' => 2];
        $list = $this->get(route('movements.index', $params))->assertOk();
        $createUrl = $list->viewData('createUrl');
        parse_str(parse_url($createUrl, PHP_URL_QUERY), $query);
        $form = $this->get($createUrl)->assertOk();
        parse_str(parse_url($form->viewData('returnUrl'), PHP_URL_QUERY), $returnQuery);
        foreach ($params as $key => $value) $this->assertEquals($value, $returnQuery[$key]);
        $this->post(route('movements.store'), ['request_key' => (string) \Illuminate\Support\Str::uuid(),
            'product_id' => $this->product->product_id, 'warehouse_id' => $this->warehouse->warehouse_id,
            'type' => 'in', 'quantity' => 1, 'context' => $query['context'],
        ])->assertRedirect($form->viewData('returnUrl'));
    }

    public function test_tampered_context_cannot_redirect_to_another_site(): void
    {
        foreach (['https://example.test', 'not-an-encrypted-context', ['bad']] as $context) {
            $form = $this->get(route('movements.create', ['context' => $context]))->assertOk();
            $this->assertSame(route('movements.index'), $form->viewData('returnUrl'));
            $this->post(route('movements.store'), ['request_key' => (string) \Illuminate\Support\Str::uuid(),
                'product_id' => $this->product->product_id, 'warehouse_id' => $this->warehouse->warehouse_id,
                'type' => 'in', 'quantity' => 1, 'context' => $context,
            ])->assertRedirect(route('movements.index'));
        }
    }

    public function test_field_errors_are_linked_to_controls_and_preserve_context(): void
    {
        $context = \App\Support\MovementListContext::encode(['search' => 'Alpha', 'sort_by' => 'quantity']);
        $createUrl = route('movements.create', ['context' => $context]);
        $this->from($createUrl)->post(route('movements.store'), ['request_key' => (string) \Illuminate\Support\Str::uuid(),
            'product_id' => '', 'warehouse_id' => '', 'type' => 'bad', 'quantity' => -1,
            'reference' => str_repeat('a', 256), 'context' => $context,
        ])->assertRedirect($createUrl)->assertSessionHasErrors(['product_id','warehouse_id','type','quantity','reference']);
        $response = $this->get($createUrl)->assertOk();
        foreach (['movement-product', 'movement-warehouse', 'movement-type', 'movement-quantity', 'movement-reference'] as $id) {
            $response->assertSee('id="'.$id.'-error"', false)->assertSee('aria-describedby="'.$id.'-error"', false);
        }
        $this->assertStringContainsString('search=Alpha', $response->viewData('returnUrl'));
    }

    public static function movementNumberSearches(): array
    {
        return [
            'displayed number' => ['MOZ-000001', true],
            'case insensitive' => ['moz-000001', true],
            'unpadded number' => ['MOZ-1', true],
            'combined words' => ['MOZ-000001 Alpha ABC-01', true],
            'all words required' => ['MOZ-000001 Zeta', false],
            'unknown number' => ['MOZ-999999', false],
            'overflow cannot match a different ID' => ['MOZ-999999999999999999999999999999', false],
            'wildcard is literal' => ['MOZ-00000%', false],
        ];
    }

    #[DataProvider('movementNumberSearches')]
    public function test_movement_number_search_matches_exact_id_in_list_and_pdf(string $search, bool $matches): void
    {
        $wanted = $this->movement();
        // The provider deliberately searches MOZ-1; MySQL does not reset AUTO_INCREMENT on rollback.
        $wanted->forceFill(['id' => 1])->save();
        // A prefix match must not accidentally include movement 10.
        $other = $this->movement();
        $other->forceFill(['id' => 10])->save();
        $params = ['search' => $search];
        $expected = $matches ? [$wanted->id] : [];
        $list = $this->get(route('movements.index', $params))->assertOk();
        $this->assertSame($expected, $list->viewData('movements')->pluck('id')->all());
        $this->assertSame($matches ? 5 : 0, $list->viewData('totalIn'));
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $data['movements']->pluck('id')->all() === $expected)->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->andReturnSelf();
        Pdf::shouldReceive('download')->once()->andReturn(response('pdf'));
        $this->get(route('export.movements', $params))->assertOk();
    }

    public static function datePresetRanges(): array
    {
        return [
            'today' => ['today', '2026-03-01', '2026-03-01'],
            'seven calendar days across month boundary' => ['last7', '2026-02-23', '2026-03-01'],
            'thirty calendar days across month boundary' => ['last30', '2026-01-31', '2026-03-01'],
            'current calendar month' => ['month', '2026-03-01', '2026-03-31'],
        ];
    }

    #[DataProvider('datePresetRanges')]
    public function test_date_presets_preserve_filters_reset_page_and_include_full_boundary_days(string $key, string $from, string $to): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-03-01 00:30:00'));
        $this->actingAs($this->user);
        $params = ['search' => 'Alpha', 'type' => 'in', 'product_id' => $this->product->product_id,
            'warehouse_id' => $this->warehouse->warehouse_id, 'user_id' => $this->user->id,
            'sort_by' => 'quantity', 'sort_dir' => 'asc', 'per_page' => 25, 'page' => 3,
            'date_from' => '2025-01-01', 'date_to' => '2025-01-31'];
        $list = $this->get(route('movements.index', $params))->assertOk();
        $preset = $list->viewData('datePresets')[$key];
        $this->assertFalse($preset['active']);
        parse_str(parse_url($preset['url'], PHP_URL_QUERY), $query);
        $this->assertSame($from, $query['date_from']);
        $this->assertSame($to, $query['date_to']);
        $this->assertArrayNotHasKey('page', $query);
        foreach (array_diff_key($params, array_flip(['date_from', 'date_to', 'page'])) as $field => $value) {
            $this->assertEquals($value, $query[$field]);
        }
        $this->movement([], \Illuminate\Support\Carbon::parse($from, 'Europe/Budapest')->subSecond()->utc()->toDateTimeString());
        $first = $this->movement([], \Illuminate\Support\Carbon::parse($from, 'Europe/Budapest')->utc()->toDateTimeString());
        $last = $this->movement([], \Illuminate\Support\Carbon::parse($to.' 23:59:59', 'Europe/Budapest')->utc()->toDateTimeString());
        $this->movement([], \Illuminate\Support\Carbon::parse($to, 'Europe/Budapest')->addDay()->utc()->toDateTimeString());
        $selected = $this->get($preset['url'])->assertOk();
        $expected = [$first->id, $last->id];
        $this->assertSame($expected, $selected->viewData('movements')->pluck('id')->all());
        $this->assertTrue($selected->viewData('datePresets')[$key]['active']);
        $this->assertSame(10, $selected->viewData('totalIn'));
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $data['movements']->pluck('id')->all() === $expected)->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->andReturnSelf();
        Pdf::shouldReceive('download')->once()->andReturn(response('pdf'));
        $this->get(route('export.movements', $query))->assertOk();
    }

    public function test_detail_product_history_link_opens_all_product_movements_without_inherited_filters(): void
    {
        $first = $this->movement();
        $second = $this->movement(['type' => 'out'], '2026-04-11 12:00:00');
        $other = Product::create(['category_id' => $this->product->category_id, 'product_name' => 'Másik', 'sku' => 'OTHER', 'price' => 100]);
        $this->movement(['product_id' => $other->product_id]);
        $context = \App\Support\MovementListContext::encode(['search' => 'BEV', 'type' => 'in', 'page' => 2]);
        $url = route('movements.index', ['product_id' => $this->product->product_id]);
        $details = $this->get(route('movements.show', ['movement' => $first, 'context' => $context]))->assertOk()
            ->assertSee('Termék mozgásai')->assertSee('href="'.$url.'"', false);
        $this->assertStringContainsString('page=2', $details->viewData('returnUrl'));
        $list = $this->get($url)->assertOk();
        $this->assertSame([$second->id, $first->id], $list->viewData('movements')->pluck('id')->all());
    }

    public static function calendarBoundaries(): array
    {
        return [
            'leap February' => ['2024-02-29 23:59:59', 'month', '2024-02-01', '2024-02-29'],
            'seven days across year boundary' => ['2026-01-01 00:00:00', 'last7', '2025-12-26', '2026-01-01'],
            'thirty days include leap day' => ['2024-03-01 12:00:00', 'last30', '2024-02-01', '2024-03-01'],
        ];
    }

    public function test_exact_product_selection_separates_products_with_identical_names_in_list_and_export(): void
    {
        $wanted = $this->movement();
        $other = Product::create(['category_id' => $this->product->category_id, 'product_name' => $this->product->product_name, 'sku' => 'ABC-02', 'price' => 100]);
        $this->movement(['product_id' => $other->product_id, 'quantity' => 20]);
        $params = ['product_id' => $this->product->product_id];
        $list = $this->get(route('movements.index', $params))->assertOk();
        $this->assertSame([$wanted->id], $list->viewData('movements')->pluck('id')->all());
        $this->assertSame(5, $list->viewData('totalIn'));
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $data['movements']->pluck('id')->all() === [$wanted->id])->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->andReturnSelf();
        Pdf::shouldReceive('download')->once()->andReturn(response('pdf'));
        $this->get(route('export.movements', $params))->assertOk();
    }

    #[DataProvider('calendarBoundaries')]
    public function test_quick_date_ranges_handle_calendar_boundaries_and_remain_fixed_in_return_context(string $now, string $key, string $from, string $to): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse($now, 'Europe/Budapest')->utc());
        $this->actingAs($this->user);
        $presets = $this->get(route('movements.index'))->assertOk()->viewData('datePresets');
        parse_str(parse_url($presets[$key]['url'], PHP_URL_QUERY), $query);
        $this->assertSame($from, $query['date_from']);
        $this->assertSame($to, $query['date_to']);
        $list = $this->get($presets[$key]['url'])->assertOk();
        $this->travel(2)->days();
        $this->actingAs($this->user); // Return context survives a new login, not a two-day idle session.
        $form = $this->get($list->viewData('createUrl'))->assertOk();
        parse_str(parse_url($form->viewData('returnUrl'), PHP_URL_QUERY), $returned);
        $this->assertSame($from, $returned['date_from']);
        $this->assertSame($to, $returned['date_to']);
    }
}
