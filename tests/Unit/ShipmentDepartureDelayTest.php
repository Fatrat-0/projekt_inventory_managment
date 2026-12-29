<?php
namespace Tests\Unit;

use App\Support\ShipmentDepartureDelay;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShipmentDepartureDelayTest extends TestCase
{
    public static function cases(): array
    {
        return [
            ['draft', null, null, null, null],
            ['draft', '2026-07-15T12:01:00Z', null, null, null],
            ['draft', '2026-07-15T12:00:00Z', null, null, null],
            ['draft', '2026-07-15T11:35:00Z', null, 'Késedelmes indulás', '25 perc késés'],
            ['draft', '2026-07-13T05:00:00Z', null, 'Késedelmes indulás', '2 nap 7 óra késés'],
            ['draft', '2026-07-15T11:59:59Z', null, 'Késedelmes indulás', 'Kevesebb mint 1 perc késés'],
            ['in_transit', '2026-07-15T11:00:00Z', '2026-07-15T11:00:00Z', null, null],
            ['in_transit', '2026-07-15T11:00:00Z', '2026-07-15T10:59:00Z', null, null],
            ['in_transit', '2026-07-15T08:00:00Z', '2026-07-15T11:15:00Z', 'Késéssel indult', '3 óra 15 perc késés'],
            ['completed', '2026-07-15T08:00:00Z', '2026-07-15T11:15:00Z', 'Késéssel indult', '3 óra 15 perc késés'],
            ['completed', '2026-07-15T08:00:00Z', null, null, null],
            ['in_transit', '2026-07-15T08:00:00Z', null, null, null],
            ['cancelled', '2026-07-15T08:00:00Z', null, null, null],
            ['cancelled', '2026-07-15T08:00:00Z', '2026-07-15T11:15:00Z', null, null],
            ['completed', '2026-03-29T01:30:00+01:00', '2026-03-29T03:30:00+02:00', 'Késéssel indult', '1 óra késés'],
            ['completed', '2026-10-25T02:30:00+02:00', '2026-10-25T02:30:00+01:00', 'Késéssel indult', '1 óra késés'],
            ['completed', '2026-01-15T08:00:00+01:00', '2026-01-15T08:25:00+01:00', 'Késéssel indult', '25 perc késés'],
        ];
    }
    #[DataProvider('cases')]
    public function test_delay_uses_instants_and_existing_states(string $status, ?string $planned, ?string $actual, ?string $label, ?string $duration): void
    {
        $result = ShipmentDepartureDelay::describe($status, $planned ? CarbonImmutable::parse($planned) : null,
            $actual ? CarbonImmutable::parse($actual) : null, CarbonImmutable::parse('2026-07-15T12:00:00Z'));
        self::assertSame($label, $result['label'] ?? null);
        self::assertSame($duration, $result['detail'] ?? null);
        if ($actual && $result) self::assertSame($result, ShipmentDepartureDelay::describe($status,
            CarbonImmutable::parse($planned), CarbonImmutable::parse($actual), CarbonImmutable::parse('2027-01-01T00:00:00Z')));
    }
    public function test_current_delay_across_both_dst_transitions_and_unknown_status(): void
    {
        foreach ([['2026-03-29T01:30:00+01:00','2026-03-29T03:30:00+02:00'],
            ['2026-10-25T02:30:00+02:00','2026-10-25T02:30:00+01:00']] as [$planned,$clock]) {
            $result=ShipmentDepartureDelay::describe('draft',CarbonImmutable::parse($planned),null,CarbonImmutable::parse($clock));
            self::assertSame(['label'=>'Késedelmes indulás','detail'=>'1 óra késés','tone'=>'danger'],$result);
        }
        self::assertNull(ShipmentDepartureDelay::describe('unknown',CarbonImmutable::parse('2026-01-01T00:00:00Z'),
            CarbonImmutable::parse('2026-01-01T01:00:00Z'),CarbonImmutable::parse('2026-01-02T00:00:00Z')));
    }

}
