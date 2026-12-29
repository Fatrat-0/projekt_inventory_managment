<?php
namespace Tests\Feature;

use App\Models\{Category, InventoryMovement, Product, Shipment, ShipmentDispatch, User, Vehicle, Warehouse};
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TimezoneUxTest extends TestCase
{
    use RefreshDatabase;
    private function fixture(string $clock): array
    {
        $this->travelTo(CarbonImmutable::parse($clock));
        $user = User::factory()->create(['role'=>'admin']);
        $this->actingAs($user);
        $warehouse = Warehouse::create(['warehouse_name'=>'UX próba']);
        $category = Category::create(['category_name'=>'UX']);
        $product = Product::create(['category_id'=>$category->getKey(),'product_name'=>'UX','sku'=>'UX','price'=>100]);
        return ['warehouse_id'=>$warehouse->getKey(),'user_id'=>$user->id,'product_id'=>$product->getKey()];
    }
    public static function periods(): array
    {
        return [
            ['2026-12-27T12:00:00Z','2026-09-29','2026-09-28T22:00:00Z'],
            ['2026-03-30T00:30:00Z','2025-12-31','2025-12-30T23:00:00Z'],
            ['2026-10-26T00:30:00Z','2026-07-29','2026-07-28T22:00:00Z'],
        ];
    }
    #[DataProvider('periods')]
    public function test_ninety_days_has_local_boundaries_and_same_movement_totals(string $clock, string $first, string $start): void
    {
        $f=$this->fixture($clock);
        foreach ([[CarbonImmutable::parse($start)->subSecond(),1],[CarbonImmutable::parse($start),2],
            [CarbonImmutable::parse($clock)->subDays(45),4],[CarbonImmutable::parse($clock),6],[CarbonImmutable::parse($clock)->addSecond(),8]] as [$at,$quantity]) {
            InventoryMovement::forceCreate($f+['type'=>'in','quantity'=>$quantity,'created_at'=>$at,'updated_at'=>$at]);
        }
        InventoryMovement::forceCreate($f+['type'=>'out','quantity'=>3,'created_at'=>CarbonImmutable::parse($clock)->subDays(45)]);
        $response=$this->get('/dashboard?days=90&chart=line')->assertOk();
        $series=$response->viewData('dailyActivity');
        self::assertCount(90,$series);
        self::assertSame($first,$series->first()['date']);
        self::assertSame(12,$series->sum('in_quantity'));
        self::assertSame(4,$response->viewData('activitySummary')['count']);
        self::assertSame(3,$response->viewData('activitySummary')['out_quantity']);
        $response->assertSee('data-activity-interactive',false)->assertSee('data-series="in"',false);
        $response->assertSee(route('movements.index',['date_from'=>$first,'date_to'=>$series->last()['date']]));
        foreach ([7,30] as $days) self::assertCount($days,$this->get('/dashboard?days='.$days)->assertOk()->viewData('dailyActivity'));
    }
    public function test_empty_graph_is_compact_but_equal_in_and_out_is_not_empty(): void
    {
        $f=$this->fixture('2026-12-27T12:00:00Z');
        $this->get('/dashboard?days=90&chart=bad')->assertRedirect(route('dashboard',['days'=>90]));
        $this->getJson('/dashboard?days=91')->assertUnprocessable()->assertJsonValidationErrors('days');
        foreach ([7,30,90] as $days) {
            $response=$this->get('/dashboard?days='.$days)->assertOk()->assertSee('data-activity-empty',false)->assertDontSee('data-activity-interactive',false)->assertDontSee('data-daily-details',false);
            if ($days===90) $response->assertDontSee('Utolsó 90 nap megtekintése'); else $response->assertSee('Utolsó 90 nap megtekintése');
        }
        foreach (['in','out'] as $type) InventoryMovement::create($f+['type'=>$type,'quantity'=>2]);
        $this->get('/dashboard')->assertOk()->assertDontSee('data-activity-empty',false)->assertSee('data-activity-interactive',false);
    }
    public function test_same_delay_is_rendered_in_both_list_views_without_changing_status(): void
    {
        $f=$this->fixture('2026-12-27T12:00:00Z');
        $base=['origin_warehouse_id'=>$f['warehouse_id'],'user_id'=>$f['user_id'],'planning_mode'=>'transfer_intent'];
        $current=Shipment::create($base+['reference'=>'Aktuális késés','status'=>'draft','planned_departure_at'=>'2026-12-27 11:35:00']);
        $past=Shipment::create($base+['reference'=>'Korábbi késés','status'=>'completed','planned_departure_at'=>'2026-12-27 08:00:00']);
        $vehicle=Vehicle::create(['name'=>'Tesztjármű']);
        ShipmentDispatch::create(['shipment_id'=>$past->id,'actor_id'=>$f['user_id'],'vehicle_id'=>$vehicle->id,'dispatched_at'=>'2026-12-27 11:15:00','snapshot'=>[]]);
        $html=$this->get(route('shipments.index'))->assertOk()->getContent();
        self::assertSame(2,substr_count($html,'Késedelmes indulás'));
        self::assertSame(2,substr_count($html,'Késéssel indult'));
        self::assertSame(2,substr_count($html,'25 perc késés'));
        self::assertSame('draft',$current->fresh()->status);
        self::assertSame('completed',$past->fresh()->status);
    }
}
