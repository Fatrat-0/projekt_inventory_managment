<?php

namespace Tests\Feature;

use App\Models\{Category, InventoryMovement, Partner, Product, Stock, User, Warehouse};
use App\Support\SessionPresentation;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BusinessTimeIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public static function days(): array
    {
        return [
            ['2026-01-15', '2026-01-14T23:00:00Z', '2026-01-15T23:00:00Z'],
            ['2026-07-16', '2026-07-15T22:00:00Z', '2026-07-16T22:00:00Z'],
            ['2026-03-29', '2026-03-28T23:00:00Z', '2026-03-29T22:00:00Z'],
            ['2026-10-25', '2026-10-24T22:00:00Z', '2026-10-25T23:00:00Z'],
            ['2027-01-01', '2026-12-31T23:00:00Z', '2027-01-01T23:00:00Z'],
        ];
    }

    private function fixture(string $end): array
    {
        $this->travelTo(CarbonImmutable::parse($end)->subSecond());
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);
        $category = Category::create(['category_name' => 'Időzóna']);
        $product = Product::create(['product_name' => 'Időzóna termék', 'sku' => 'TIME-INTEGRATION', 'price' => 100, 'category_id' => $category->getKey()]);
        $warehouse = Warehouse::create(['warehouse_name' => 'Időzóna raktár']);
        $partner = Partner::create(['name' => 'Időzóna partner', 'type' => 'both']);
        Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(), 'quantity' => 100]);
        return compact('user', 'product', 'warehouse', 'partner');
    }

    private function movement(array $f, CarbonImmutable $at, int $quantity): InventoryMovement
    {
        return InventoryMovement::forceCreate(['product_id' => $f['product']->getKey(), 'warehouse_id' => $f['warehouse']->getKey(),
            'partner_id' => $f['partner']->id, 'user_id' => $f['user']->id, 'type' => 'in', 'quantity' => $quantity,
            'created_at' => $at, 'updated_at' => $at]);
    }

    #[DataProvider('days')]
    public function test_list_analytics_and_pdf_share_the_same_local_day(string $day, string $start, string $end): void
    {
        $f = $this->fixture($end);
        $first = CarbonImmutable::parse($start); $last = CarbonImmutable::parse($end);
        $this->movement($f, $first->subSecond(), 1);
        $a = $this->movement($f, $first, 2);
        $b = $this->movement($f, $last->subSecond(), 4);
        $this->movement($f, $last, 8);
        $filters = ['date_from' => $day, 'date_to' => $day];
        foreach ([$filters, $filters + ['partner_analysis' => '1']] as $query) {
            $rows = $this->get(route('movements.index', $query))->assertOk()->viewData('movements');
            self::assertSame([$b->id, $a->id], $rows->pluck('id')->all());
        }
        $product = $this->get(route('products.statistics', $filters))->assertOk();
        self::assertSame(6, $product->viewData('analytics')['items'][0]['external_in']);
        self::assertSame([$day], array_keys($product->viewData('analytics')['timeline']));
        $partner = $this->get(route('partners.statistics', $filters))->assertOk();
        self::assertSame(6, $partner->viewData('analytics')['items'][0]['external_in']);
        self::assertSame([$day], array_keys($partner->viewData('analytics')['timeline']));
        Pdf::shouldReceive('loadView')->once()->withArgs(function ($view, $data) use ($a, $b, $day) {
            self::assertSame('pdf.movements', $view);
            self::assertSame([$b->id, $a->id], $data['movements']->pluck('id')->all());
            self::assertStringContainsString(str_replace('-', '.', $day).'. 00:00', view($view, $data)->render());
            return true;
        })->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->andReturnSelf();
        Pdf::shouldReceive('download')->once()->andReturn(response('pdf'));
        $this->get(route('export.movements', $filters))->assertOk();
    }

    #[DataProvider('days')]
    public function test_dashboard_sql_aggregates_local_days_without_timezone_tables(string $day, string $start, string $end): void
    {
        $f = $this->fixture($end);
        $this->movement($f, CarbonImmutable::parse($start)->subSecond(), 1);
        $this->movement($f, CarbonImmutable::parse($start), 2);
        $this->movement($f, CarbonImmutable::parse($end)->subSecond(), 4);
        $this->movement($f, CarbonImmutable::parse($end), 8);
        $response = $this->get('/dashboard')->assertOk();
        $row = $response->viewData('dailyActivity')->firstWhere('date', $day);
        self::assertSame(2, $row['in_count']);
        self::assertSame(6, $row['in_quantity']);
        self::assertSame($day, $response->viewData('dailyActivity')->last()['date']);
        self::assertCount(7, $response->viewData('dailyActivity'));
    }

    public function test_repeated_autumn_hour_has_distinct_iso_but_identical_human_time(): void
    {
        self::assertSame('2026.10.25. 02:30', SessionPresentation::dateTime('2026-10-25T00:30:00Z'));
        self::assertSame('2026.10.25. 02:30', SessionPresentation::dateTime('2026-10-25T01:30:00Z'));
        $f = $this->fixture('2026-07-15T22:30:01Z');
        $html = $this->get('/profile/munkamenetek')->assertOk();
        $html->assertSee('2026.07.16. 00:30');
        $row = \App\Models\AuthSession::findOrFail(session(\App\Services\SessionRegistry::KEY));
        $this->withHeader('X-Session-Page', app(\App\Services\SessionRegistry::class)->timing($row, $f['user'])['scope']);
        $this->getJson('/munkamenet/allapot')->assertOk()->assertJsonPath('presentation.idle', '2026.07.16. 00:45');
        self::assertSame('2026-07-15T22:30:00.000000Z', $row->authenticated_at->toISOString());
    }
    public function test_email_duration_matches_actual_deadline_across_dst_without_sending_mail(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-29T00:30:00Z'));
        \Illuminate\Support\Facades\Notification::fake();
        config(['account_security.action_expire_minutes' => 60]);
        $user = User::factory()->create(['role' => 'admin']);
        app(\App\Services\AccountActions::class)->issue($user, 'verify');
        $row = \Illuminate\Support\Facades\DB::table('account_actions')->where('user_id', $user->id)->first();
        self::assertSame('2026-03-29 01:30:00', $row->expires_at);
        self::assertSame(3600, CarbonImmutable::parse($row->expires_at, 'UTC')->timestamp - now()->timestamp);
        $mail = (new \App\Notifications\AccountActionLink('https://example.test/test-only', 'verify', 60))->toMail($user);
        foreach (['emails.security', 'emails.security-text'] as $view) {
            self::assertStringContainsString('60 percig érvényes', view($view, $mail->viewData)->render());
        }
        // Duration-only email contract: do not invent a local deadline at delivery time.
        self::assertSame('2026.03.29. 03:30', SessionPresentation::dateTime($row->expires_at));
    }

    public static function seederClocks(): array
    {
        return [
            ['2026-03-30T06:00:00Z', '2026-03-05 06:00:00', '2026.03.05. 07:00'],
            ['2026-10-26T07:00:00Z', '2026-10-01 05:00:00', '2026.10.01. 07:00'],
        ];
    }

    #[DataProvider('seederClocks')]
    public function test_future_demo_generation_uses_local_calendar_days_and_utc_storage(string $now, string $stored, string $display): void
    {
        $this->travelTo(CarbonImmutable::parse($now));
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $movement = InventoryMovement::where('reference', 'like', 'BEV-2026/001 (%')->sole();
        self::assertSame($stored, $movement->getRawOriginal('created_at'));
        self::assertSame($display, SessionPresentation::dateTime($movement->created_at));
        self::assertTrue($movement->created_at->lte($movement->updated_at));
    }

    public function test_effective_analysis_range_is_validated_after_applying_defaults(): void
    {
        $this->fixture('2026-07-15T22:30:01Z');
        foreach (['products.statistics', 'products.abc', 'partners.statistics', 'reports.product-statistics', 'reports.product-abc', 'reports.partner-statistics'] as $name) {
            foreach ([['date_from' => '2026-07-17'], ['date_to' => '1000-01-01']] as $query) {
                $this->getJson(route($name, $query))->assertUnprocessable()->assertJsonValidationErrors('date_from');
            }
        }
    }

    public function test_unsupported_calendar_year_is_rejected_before_it_reaches_the_business_helper(): void
    {
        $this->fixture('2026-07-15T22:30:01Z');
        foreach (['movements.index', 'export.movements', 'products.statistics', 'partners.statistics'] as $name) {
            $this->getJson(route($name, ['date_from' => '0000-01-01']))
                ->assertUnprocessable()->assertJsonValidationErrors('date_from');
        }
    }

    public static function dashboardMidnights(): array
    {
        return [
            ['2026-07-15T22:30:01Z', 7, '2026-07-16', '2026-07-10', '2026-07-09T22:00:00Z'],
            ['2026-03-29T22:30:01Z', 30, '2026-03-30', '2026-03-01', '2026-02-28T23:00:00Z'],
            ['2026-10-25T23:30:01Z', 30, '2026-10-26', '2026-09-27', '2026-09-26T22:00:00Z'],
            ['2026-12-31T23:30:01Z', 30, '2027-01-01', '2026-12-03', '2026-12-02T23:00:00Z'],
        ];
    }

    #[DataProvider('dashboardMidnights')]
    public function test_dashboard_period_links_and_asof_cutoff_at_local_midnight(string $clock, int $days, string $today, string $first, string $start): void
    {
        $f = $this->fixture($clock);
        $this->movement($f, CarbonImmutable::parse($start)->subSecond(), 1);
        $this->movement($f, CarbonImmutable::parse($start), 2);
        $this->movement($f, CarbonImmutable::instance(now()), 4);
        $this->movement($f, CarbonImmutable::instance(now())->addSecond(), 8);
        $response = $this->get(route('dashboard', ['days' => $days]))->assertOk();
        $series = $response->viewData('dailyActivity');
        self::assertCount($days, $series);
        self::assertSame($first, $series->first()['date']);
        self::assertSame($today, $series->last()['date']);
        self::assertSame(6, $series->sum('in_quantity'));
        self::assertSame(4, $series->last()['in_quantity']);
        $response->assertSee(route('movements.index', ['date_from' => $first, 'date_to' => $today]));
        $presets = (new \App\Queries\MovementListing(\Illuminate\Http\Request::create('/movements')))->datePresets();
        self::assertSame($today, $presets['today']['from']);
        self::assertSame($today, $presets['today']['to']);
    }

    #[DataProvider('days')]
    public function test_single_ended_filters_keep_the_same_inclusive_and_exclusive_bounds(string $day, string $start, string $end): void
    {
        $f = $this->fixture($end);
        $before = $this->movement($f, CarbonImmutable::parse($start)->subSecond(), 1);
        $first = $this->movement($f, CarbonImmutable::parse($start), 2);
        $last = $this->movement($f, CarbonImmutable::parse($end)->subSecond(), 4);
        $after = $this->movement($f, CarbonImmutable::parse($end), 8);
        foreach ([['date_from', [$after->id, $last->id, $first->id]], ['date_to', [$last->id, $first->id, $before->id]]] as [$field, $expected]) {
            $response = $this->get(route('movements.index', [$field => $day]))->assertOk();
            self::assertSame($expected, $response->viewData('movements')->pluck('id')->all());
        }
    }

    public function test_pdf_generation_time_and_filename_use_the_same_local_new_year(): void
    {
        $this->fixture('2026-12-31T23:30:01Z');
        Pdf::shouldReceive('loadView')->once()->withArgs(function ($view, $data) {
            self::assertSame('pdf.movements', $view);
            self::assertStringContainsString('Készült: 2027.01.01. 00:30', view($view, $data)->render());
            self::assertSame('2026-12-31T23:30:00+00:00', $data['exportedAt']->utc()->toIso8601String());
            return true;
        })->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->andReturnSelf();
        Pdf::shouldReceive('download')->once()->with('keszletmozgasok_2027-01-01.pdf')->andReturn(response('pdf'));
        $this->get(route('export.movements'))->assertOk();
    }

}
