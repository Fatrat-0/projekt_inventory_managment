<?php

namespace Tests\Unit;

use App\Support\BusinessTime;
use Carbon\{Carbon, CarbonImmutable};
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BusinessTimeTest extends TestCase
{
    public static function instants(): array
    {
        return [
            ['2026-01-15T08:00:00Z', '2026-01-15 09:00:00+01:00'],
            ['2026-07-15T08:00:00Z', '2026-07-15 10:00:00+02:00'],
            ['2026-07-15T22:30:00Z', '2026-07-16 00:30:00+02:00'],
            ['2026-03-29T00:59:59Z', '2026-03-29 01:59:59+01:00'],
            ['2026-03-29T01:00:00Z', '2026-03-29 03:00:00+02:00'],
            ['2026-10-25T00:30:00Z', '2026-10-25 02:30:00+02:00'],
            ['2026-10-25T01:30:00Z', '2026-10-25 02:30:00+01:00'],
        ];
    }

    #[DataProvider('instants')]
    public function test_instants_and_offset_aware_local_objects_round_trip(string $utc, string $local): void
    {
        $time = Carbon::parse($utc);
        $snapshot = $time->format('c');
        $budapest = BusinessTime::local($time);
        self::assertSame($local, $budapest->format('Y-m-d H:i:sP'));
        self::assertSame($time->timestamp, BusinessTime::localToUtc($budapest)->timestamp);
        self::assertSame($time->timestamp, BusinessTime::localToUtc(CarbonImmutable::parse($local))->timestamp);
        self::assertSame($snapshot, $time->format('c'));
        self::assertInstanceOf(CarbonImmutable::class, $budapest);
    }

    public static function days(): array
    {
        return [
            ['2026-01-15', '2026-01-14 23:00:00', '2026-01-15 23:00:00', 24],
            ['2026-07-15', '2026-07-14 22:00:00', '2026-07-15 22:00:00', 24],
            ['2026-03-29', '2026-03-28 23:00:00', '2026-03-29 22:00:00', 23],
            ['2026-10-25', '2026-10-24 22:00:00', '2026-10-25 23:00:00', 25],
            ['2028-02-29', '2028-02-28 23:00:00', '2028-02-29 23:00:00', 24],
            ['2026-12-31', '2026-12-30 23:00:00', '2026-12-31 23:00:00', 24],
        ];
    }

    #[DataProvider('days')]
    public function test_half_open_business_days(string $date, string $start, string $end, int $hours): void
    {
        $range = BusinessTime::range($date, $date);
        self::assertSame($start, $range['start']->toDateTimeString());
        self::assertSame($end, $range['end']->toDateTimeString());
        self::assertSame($hours * 3600, $range['end']->timestamp - $range['start']->timestamp);
        self::assertSame('UTC', $range['start']->timezoneName);
        $contains = fn ($t) => $t->gte($range['start']) && $t->lt($range['end']);
        self::assertTrue($contains($range['start']));
        self::assertFalse($contains($range['end']));
        self::assertFalse($contains($range['start']->subSecond()));
        self::assertTrue($contains($range['end']->subSecond()));
        self::assertSame($date, BusinessTime::date($date));
    }

    public static function periods(): array
    {
        return [
            ['today', '2026-07-15T22:30:00Z', '2026-07-15 22:00:00', '2026-07-16 22:00:00'],
            ['yesterday', '2026-07-15T22:30:00Z', '2026-07-14 22:00:00', '2026-07-15 22:00:00'],
            ['week', '2026-03-29T12:00:00Z', '2026-03-22 23:00:00', '2026-03-29 22:00:00'],
            ['month', '2026-03-29T12:00:00Z', '2026-02-28 23:00:00', '2026-03-31 22:00:00'],
            ['year', '2026-07-15T12:00:00Z', '2025-12-31 23:00:00', '2026-12-31 23:00:00'],
            ['week', '2026-01-05T08:00:00Z', '2026-01-04 23:00:00', '2026-01-11 23:00:00'],
        ];
    }

    #[DataProvider('periods')]
    public function test_calendar_periods(string $period, string $reference, string $start, string $end): void
    {
        $at = Carbon::parse($reference);
        $range = BusinessTime::period($period, $at);
        self::assertSame($start, $range['start']->toDateTimeString());
        self::assertSame($end, $range['end']->toDateTimeString());
        self::assertSame($reference, $at->format('Y-m-d\TH:i:s\Z'));
    }

    public function test_formatting_date_range_and_current_local_date_are_explicit(): void
    {
        self::assertSame('2026.01.05. 08:03', BusinessTime::format(CarbonImmutable::parse('2026-01-05T07:03:00Z')));
        self::assertSame('Nem ismert', BusinessTime::format(null));
        self::assertSame('—', BusinessTime::format(null, '—'));
        $at = CarbonImmutable::parse('2026-07-15T22:30:00Z');
        self::assertSame('2026-07-16', BusinessTime::today($at));
        self::assertSame('2026.07.16. 00:30', BusinessTime::format($at->timestamp));
        self::assertSame('2026-07-15T22:30:00.000000Z', $at->toISOString());
        $range = BusinessTime::range('2026-03-28', '2026-03-30');
        self::assertSame('2026-03-27 23:00:00', $range['start']->toDateTimeString());
        self::assertSame('2026-03-30 22:00:00', $range['end']->toDateTimeString());
        CarbonImmutable::setTestNow($at);
        try { self::assertSame('2026-07-16', BusinessTime::today()); }
        finally { CarbonImmutable::setTestNow(); }
    }

    public static function invalidDates(): array
    {
        return [['2026-02-29'], ['2026-13-01'], ['2026-2-01'], ['2026-01-01T00:00:00Z'], [''], ['0000-01-01']];
    }

    #[DataProvider('invalidDates')]
    public function test_invalid_calendar_dates_are_rejected(string $date): void
    {
        $this->expectException(InvalidArgumentException::class);
        BusinessTime::date($date);
    }

    public function test_reversed_range_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BusinessTime::range('2026-07-16', '2026-07-15');
    }

    public function test_invalid_budapest_offset_cannot_fabricate_a_local_time(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BusinessTime::localToUtc(CarbonImmutable::parse('2026-03-29T02:30:00+01:00'));
    }

    public function test_unsupported_period_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BusinessTime::period('unknown');
    }
}
