<?php
namespace Tests\Feature;

use App\Models\{Shipment, ShipmentDispatch, Stock, User};
use App\Services\{ShipmentPlanReader, ShipmentReceiving};
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShipmentArrivalWarningsTest extends TestCase
{
    use RefreshDatabase;
    private function dispatch(): array
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-24T10:00:00Z'));
        $this->seed(DatabaseSeeder::class);
        $user=User::where('email','admin@raktar.hu')->sole();$this->actingAs($user);
        $shipment=Shipment::where('reference','4/A bemutató – Kapacitás rendben')->sole();
        $this->postJson(route('shipment-plans.dispatch.store',$shipment),['operation_key'=>(string)Str::uuid(),
            'version'=>$shipment->version,'confirmed'=>true])->assertOk();
        return [$shipment->fresh(),$user];
    }
    private function plan(Shipment $shipment): array
    {
        $this->actingAs(User::where('email','admin@raktar.hu')->sole());
        return $this->get(route('shipments.index',['search'=>$shipment->shipment_number]))->assertOk()->viewData('plans')->items()[0];
    }
    private function receive(User $user,Shipment $shipment,$line,int $quantity): void
    {
        $this->actingAs($user);
        $stop=$line->stop()->first();app(ShipmentReceiving::class)->receive($user,$shipment,$stop,[
            'operation_key'=>(string)Str::uuid(),'version'=>$stop->receiving_version,'confirmed'=>true,
            'items'=>[['transit_item_id'=>$line->id,'quantity'=>$quantity]],
        ]);
    }
    public function test_real_partial_receipts_stop_current_delay_and_preserve_frozen_intent_history(): void
    {
        [$shipment,$user]=$this->dispatch();$lines=$shipment->transitItems()->orderBy('id')->get();
        foreach($lines as $index=>$line)$line->intent()->update(['requested_arrival_at'=>now()->addHours($index===0?1:72),'requested_arrival_date'=>null]);
        $this->travel(3)->hours();
        $before=Stock::orderBy('id')->get()->toArray();
        $warnings=$this->plan($shipment)['arrival_warnings'];
        self::assertSame('1 igény érkezési határideje lejárt',$warnings[0]['label']);
        self::assertSame('Legnagyobb késés: 2 óra',$warnings[0]['detail']);
        self::assertSame($before,Stock::orderBy('id')->get()->toArray());
        $this->receive($user,$shipment,$lines[0],1);
        self::assertSame('1 igény érkezési határideje lejárt',$this->plan($shipment)['arrival_warnings'][0]['label']);
        $this->travel(1)->hours();$this->receive($user,$shipment,$lines[0],$lines[0]->dispatched_quantity-1);
        $warnings=$this->plan($shipment)['arrival_warnings'];
        self::assertCount(1,$warnings);self::assertSame('1 igény késéssel átvéve',$warnings[0]['label']);
        self::assertSame('Legnagyobb késés: 3 óra',$warnings[0]['detail']);
        $this->travel(30)->hours();self::assertSame($warnings,$this->plan($shipment)['arrival_warnings']);
        self::assertSame('in_transit',$shipment->fresh()->status);
        $this->travel(46)->hours();
        self::assertSame('2 igény érkezési határideje lejárt',$this->plan($shipment)['arrival_warnings'][0]['label']);
        foreach($lines->slice(1) as $line)$this->receive($user,$shipment,$line,$line->dispatched_quantity);
        self::assertSame('completed',$shipment->fresh()->status);
        $history=$this->plan($shipment)['arrival_warnings'];
        self::assertSame('3 igény késéssel átvéve',$history[0]['label']);
        $this->travel(2)->days();self::assertSame($history,$this->plan($shipment)['arrival_warnings']);
    }
    public function test_long_trip_and_query_count_do_not_grow_per_shipment(): void
    {
        [$shipment,$user]=$this->dispatch();$this->travel(42)->days();
        $warnings=$this->plan($shipment)['arrival_warnings'];self::assertSame('Hosszú ideje úton',$warnings[0]['label']);
        $ids=[$shipment->id];
        for($i=0;$i<3;$i++){
            $other=Shipment::create(['origin_warehouse_id'=>$shipment->origin_warehouse_id,'user_id'=>$user->id,'status'=>'in_transit',
                'planning_mode'=>'transfer_intent','reference'=>'Üres történeti példa '.$i]);
            ShipmentDispatch::create(['shipment_id'=>$other->id,'actor_id'=>$user->id,'vehicle_id'=>$shipment->vehicle_id,
                'dispatched_at'=>'2026-10-24 10:00:00','snapshot'=>[]]);$ids[]=$other->id;
        }
        $counts=[];DB::enableQueryLog();
        foreach([[$shipment->id],$ids] as $set){
            DB::flushQueryLog();app(ShipmentPlanReader::class)->plans(Shipment::whereIn('id',$set),['per_page'=>100]);$counts[]=count(DB::getQueryLog());
        }
        DB::disableQueryLog();self::assertSame($counts[0],$counts[1]);
        foreach($shipment->transitItems as $line)$line->intent()->update(['requested_arrival_at'=>now()->subHour(),'requested_arrival_date'=>null]);
        $shipment->intentAssignments()->first()->update(['detached_at'=>now()]);
        self::assertSame('2 igény érkezési határideje lejárt',$this->plan($shipment)['arrival_warnings'][0]['label']);
    }
}
