<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/** Instants enter as timezone-aware objects/Unix seconds; calendar dates enter as strict Y-m-d. */
final class BusinessTime
{
    public static function utc(DateTimeInterface|int $instant): CarbonImmutable
    {
        return is_int($instant)
            ? CarbonImmutable::createFromTimestampUTC($instant)
            : CarbonImmutable::instance($instant)->utc();
    }

    public static function local(DateTimeInterface|int $instant): CarbonImmutable
    {
        return self::utc($instant)->setTimezone(config('time.business_timezone'));
    }

    /** A local object must already identify its offset/instant; no ambiguous wall-clock string parser. */
    public static function localToUtc(DateTimeInterface $local): CarbonImmutable
    {
        $instant = self::utc($local);
        if ($local->format('Y-m-d H:i:sP') !== self::local($instant)->format('Y-m-d H:i:sP')) {
            throw new InvalidArgumentException('Az időpont nem a budapesti időzóna érvényes helyi időpontja.');
        }

        return $instant;
    }

    public static function today(?DateTimeInterface $at = null): string
    {
        return self::local($at ?? CarbonImmutable::now('UTC'))->toDateString();
    }

    /** Presentation only. Null is explicit; ISO/API serialization is never changed. */
    public static function format(DateTimeInterface|int|null $instant, string $unknown = 'Nem ismert'): string
    {
        return $instant === null ? $unknown
            : self::utc($instant)->setTimezone(config('time.display_timezone'))->format('Y.m.d. H:i');
    }

    /** DATE is a calendar value, not an instant. Validation never performs a timezone conversion. */
    public static function date(string $date): string
    {
        self::calendarDate($date);

        return $date;
    }

    /** Inclusive local dates become [start, end) UTC instants; no 86400-second assumption. */
    public static function range(string $from, string $through): array
    {
        $start = self::calendarDate($from);
        $last = self::calendarDate($through);
        if ($last->lt($start)) {
            throw new InvalidArgumentException('A záró dátum nem lehet korábbi a kezdő dátumnál.');
        }

        return ['start' => $start->utc(), 'end' => $last->addDay()->utc()];
    }

    /** Monday-based calendar periods; the optional reference is always an absolute instant. */
    public static function period(string $period, ?DateTimeInterface $at = null): array
    {
        $day = self::calendarDate(self::today($at));
        [$start, $end] = match ($period) {
            'today' => [$day, $day->addDay()],
            'yesterday' => [$day->subDay(), $day],
            'week' => [$day->startOfWeek(1), $day->startOfWeek(1)->addWeek()],
            'month' => [$day->startOfMonth(), $day->startOfMonth()->addMonth()],
            'year' => [$day->startOfYear(), $day->startOfYear()->addYear()],
            default => throw new InvalidArgumentException('Ismeretlen üzleti időszak.'),
        };

        return ['start' => $start->utc(), 'end' => $end->utc()];
    }

    private static function calendarDate(string $date): CarbonImmutable
    {
        if (!preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $date)) {
            throw new InvalidArgumentException('A dátumot ÉÉÉÉ-HH-NN formátumban add meg.');
        }
        $parts = array_map('intval', explode('-', $date));
        if (!checkdate($parts[1], $parts[2], $parts[0])) {
            throw new InvalidArgumentException('Érvénytelen naptári dátum.');
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $date, config('time.business_timezone'));
    }
}
