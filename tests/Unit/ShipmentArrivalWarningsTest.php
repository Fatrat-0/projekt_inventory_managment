<?php
namespace Tests\Unit;

use App\Models\{Shipment, ShipmentDispatch, ShipmentStop, ShipmentTransitItem, TransferIntent};
use App\Support\ShipmentArrivalWarnings;
use Carbon\CarbonImmutable as Time;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShipmentArrivalWarningsTest extends TestCase
{
    private function shipment(string $start, array $lines = [], string $status = 'in_transit'): Shipment
    {
        return (new Shipment(['status'=>$status]))->setRelation('dispatch', new ShipmentDispatch(['dispatched_at'=>Time::parse($start)->utc()]))
            ->setRelation('transitItems',new Collection($lines));
    }
    private function line(int $id, ?string $due = null, ?string $date = null, int $remaining = 10, ?string $received = null): ShipmentTransitItem
    {
        $intent=(new TransferIntent)->forceFill(['id'=>$id,'status'=>'approved','requested_arrival_at'=>$due,'requested_arrival_date'=>$date]);
        return (new ShipmentTransitItem)->forceFill(['dispatched_quantity'=>10,'remaining_quantity'=>$remaining,
            'status'=>$remaining===0?'received':'in_transit','latest_receipt_at'=>$received,'receipted_quantity'=>$remaining===0?10:0])
            ->setRelation('intent',$intent)->setRelation('stop',new ShipmentStop);
    }
    public static function journeys(): array
    {
        return [
            ['2026-12-26T12:00:01Z','2026-12-27T12:00:00Z',false],
            ['2026-12-26T12:00:00Z','2026-12-27T12:00:00Z',false],
            ['2026-12-26T11:59:59Z','2026-12-27T12:00:00Z',true],
            ['2026-11-15T13:00:00Z','2026-12-27T12:00:00Z',true],
            ['2026-12-28T12:00:00Z','2026-12-27T12:00:00Z',false],
            ['2026-03-28T12:00:00+01:00','2026-03-29T12:00:00+02:00',false],
            ['2026-10-24T12:00:00+02:00','2026-10-25T12:00:00+01:00',true],
        ];
    }
    #[DataProvider('journeys')]
    public function test_long_journey_uses_elapsed_hours(string $start,string $clock,bool $expected): void
    {
        $warnings=ShipmentArrivalWarnings::describe($this->shipment($start),Time::parse($clock));
        self::assertSame($expected,$warnings!==[]);
        if($expected) self::assertSame('Hosszú ideje úton',$warnings[0]['label']);
    }
    public function test_unstarted_missing_departure_and_terminal_states_have_no_current_warning(): void
    {
        foreach (['draft','completed','cancelled'] as $status) self::assertSame([],ShipmentArrivalWarnings::describe(
            $this->shipment('2026-01-01T00:00:00Z',[],$status),Time::parse('2026-12-27T12:00:00Z')));
        $shipment=$this->shipment('2026-01-01T00:00:00Z')->setRelation('dispatch',null);
        self::assertSame([],ShipmentArrivalWarnings::describe($shipment,Time::parse('2026-12-27T12:00:00Z')));
    }
    public function test_each_pending_intent_is_counted_once_and_future_deadline_does_not_hide_overdue(): void
    {
        $a=$this->line(1,'2026-12-27T09:00:00Z');$b=$this->line(2,'2026-12-27T13:00:00Z');
        $c=$this->line(3,'2026-12-27T11:00:00Z',remaining:5);
        $warnings=ShipmentArrivalWarnings::describe($this->shipment('2026-12-25T00:00:00Z',[$a,$a,$b,$c]),Time::parse('2026-12-27T12:00:00Z'));
        self::assertCount(1,$warnings);self::assertSame('2 igény érkezési határideje lejárt',$warnings[0]['label']);
        self::assertSame('Legnagyobb késés: 3 óra',$warnings[0]['detail']);self::assertSame('danger',$warnings[0]['tone']);
        foreach(['2026-12-27T12:00:00Z','2026-12-28T12:00:00Z'] as $due) self::assertSame([],ShipmentArrivalWarnings::describe(
            $this->shipment('2026-12-25T00:00:00Z',[$this->line(4,$due)]),Time::parse('2026-12-27T12:00:00Z')));
    }
    public static function dates(): array
    {
        return [['2026-03-29','2026-03-29T22:00:00Z'],['2026-10-25','2026-10-25T23:00:00Z'],['2026-12-31','2026-12-31T23:00:00Z']];
    }
    #[DataProvider('dates')]
    public function test_date_has_priority_and_spans_the_complete_local_day(string $day,string $end): void
    {
        $shipment=$this->shipment(Time::parse($end)->subDays(3)->toISOString(),[$this->line(1,'2020-01-01T00:00:00Z',$day)]);
        self::assertSame([],ShipmentArrivalWarnings::describe($shipment,Time::parse($end)));
        $warnings=ShipmentArrivalWarnings::describe($shipment,Time::parse($end)->addSecond());
        self::assertSame('1 igény érkezési határideje lejárt',$warnings[0]['label']);
    }
    public function test_receipt_history_is_frozen_and_does_not_use_stop_or_admin_completion_time(): void
    {
        $line=$this->line(1,'2026-12-27T09:00:00Z',remaining:0,received:'2026-12-27T10:00:00Z');
        $shipment=$this->shipment('2026-12-26T00:00:00Z',[$line],'completed');
        $first=ShipmentArrivalWarnings::describe($shipment,Time::parse('2026-12-27T12:00:00Z'));
        self::assertSame('1 igény késéssel átvéve',$first[0]['label']);self::assertSame('Legnagyobb késés: 1 óra',$first[0]['detail']);
        self::assertSame($first,ShipmentArrivalWarnings::describe($shipment,Time::parse('2027-01-01T00:00:00Z')));
        foreach([null,'2026-12-27T08:00:00Z','2026-12-27T09:00:00Z','2027-01-01T01:00:00Z'] as $at){
            $line->latest_receipt_at=$at;self::assertSame([],ShipmentArrivalWarnings::describe($shipment,Time::parse('2026-12-27T12:00:00Z')));
        }
        $line->latest_receipt_at='2026-12-27T10:00:00Z';$line->receipted_quantity=9;
        self::assertSame([],ShipmentArrivalWarnings::describe($shipment,Time::parse('2026-12-27T12:00:00Z')));
    }
    public function test_closed_stops_and_nonapproved_intents_are_not_currently_late(): void
    {
        foreach(['cancelled','rejected','pending_approval'] as $status){
            $line=$this->line(1,'2026-12-26T00:00:00Z');$line->intent->status=$status;
            self::assertSame([],ShipmentArrivalWarnings::describe($this->shipment('2026-12-25T00:00:00Z',[$line]),Time::parse('2026-12-27T12:00:00Z')));
        }
        $line=$this->line(1,'2026-12-26T00:00:00Z');$line->stop->received_at='2026-12-26T00:00:00Z';
        self::assertSame([],ShipmentArrivalWarnings::describe($this->shipment('2026-12-25T00:00:00Z',[$line]),Time::parse('2026-12-27T12:00:00Z')));
    }
    public function test_incomplete_legacy_dates_do_not_become_invented_deadlines(): void
    {
        foreach (['0000-00-00','nem dátum'] as $date) {
            $line=$this->line(1,date:$date);
            $warnings=ShipmentArrivalWarnings::describe($this->shipment('2026-12-25T00:00:00Z',[$line]),Time::parse('2026-12-27T12:00:00Z'));
            self::assertSame('Hosszú ideje úton',$warnings[0]['label']);
        }
        $line=$this->line(1);$line->intent->setRawAttributes(['id'=>1,'status'=>'approved','requested_arrival_at'=>'0000-00-00 00:00:00','requested_arrival_date'=>null]);
        $warnings=ShipmentArrivalWarnings::describe($this->shipment('2026-12-25T00:00:00Z',[$line]),Time::parse('2026-12-27T12:00:00Z'));
        self::assertSame('Hosszú ideje úton',$warnings[0]['label']);
    }

}
