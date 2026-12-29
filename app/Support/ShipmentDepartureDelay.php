<?php

namespace App\Support;

use DateTimeInterface;

/** Read-only presentation, using elapsed seconds rather than local wall-clock subtraction. */
final class ShipmentDepartureDelay
{
    public static function describe(string $status, ?DateTimeInterface $planned, ?DateTimeInterface $actual, DateTimeInterface $asOf): ?array
    {
        if ($planned === null || $status === 'cancelled') return null;
        if ($actual !== null && in_array($status, ['draft', 'in_transit', 'completed'], true)) {
            $seconds = $actual->getTimestamp() - $planned->getTimestamp();
            $label = 'Késéssel indult';
            $tone = 'warning';
        } elseif ($status === 'draft') {
            $seconds = $asOf->getTimestamp() - $planned->getTimestamp();
            $label = 'Késedelmes indulás';
            $tone = 'danger';
        } else return null;
        if ($seconds <= 0) return null;

        return ['label' => $label, 'detail' => self::duration($seconds).' késés', 'tone' => $tone];
    }

    public static function duration(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $parts = $days > 0 ? [$days.' nap', $hours ? $hours.' óra' : null]
            : [$hours ? $hours.' óra' : null, $minutes % 60 ? ($minutes % 60).' perc' : null];
        return $minutes === 0 ? 'Kevesebb mint 1 perc' : implode(' ', array_filter($parts));
    }
}
