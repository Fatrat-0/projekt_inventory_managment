<?php

namespace App\Support;

use App\Models\{Shipment, ShipmentTransitItem, TransferIntent};
use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Read-only receipt/deadline presentation; never infers a physical arrival from finished_at/updated_at. */
final class ShipmentArrivalWarnings
{
    public const LONG_TRANSIT_SECONDS = 24 * 60 * 60;

    /** Caller eager-loads dispatch and transitItems(intent, stop), with receipt MAX/SUM projections. */
    public static function describe(Shipment $shipment, DateTimeInterface $asOf): array
    {
        if (!in_array($shipment->status, ['in_transit', 'completed'], true)
            || !$shipment->relationLoaded('dispatch') || !$shipment->relationLoaded('transitItems')) return [];
        $start = $shipment->dispatch?->dispatched_at;
        if (!$start || $start->getTimestamp() > $asOf->getTimestamp()) return [];
        $elapsed = $asOf->getTimestamp() - $start->getTimestamp();
        $current = []; $history = []; $seen = []; $hasDeadline = false; $hasPending = false;
        foreach ($shipment->transitItems as $line) {
            if (!$line->relationLoaded('intent') || !$line->relationLoaded('stop')) continue;
            $intent = $line->intent; $stop = $line->stop;
            if (!$intent || !$stop || $intent->status !== 'approved' || isset($seen[$intent->id])) continue;
            $seen[$intent->id] = true;
            $quantity = (int) $line->dispatched_quantity; $remaining = (int) $line->remaining_quantity;
            if ($quantity < 1 || $remaining < 0 || $remaining > $quantity) continue;
            $deadline = self::deadline($intent);
            if ($remaining === 0 && $line->status === ShipmentTransitItem::RECEIVED) {
                $receivedAt = self::receiptTime($line->latest_receipt_at);
                if ($deadline && (int) $line->receipted_quantity === $quantity && $receivedAt
                    && $receivedAt->gte($start) && $receivedAt->getTimestamp() <= $asOf->getTimestamp()) {
                    $delay = $receivedAt->getTimestamp() - $deadline->getTimestamp();
                    if ($delay > 0) $history[$intent->id] = $delay;
                }
            } elseif ($remaining > 0 && $line->status === ShipmentTransitItem::IN_TRANSIT && $stop->received_at === null) {
                $hasPending = true;
                if ($deadline) {
                    $hasDeadline = true;
                    $delay = $asOf->getTimestamp() - $deadline->getTimestamp();
                    if ($delay > 0 && $shipment->status === 'in_transit') $current[$intent->id] = $delay;
                }
            }
        }
        $warnings = [];
        if ($current) $warnings[] = ['label' => count($current).' igény érkezési határideje lejárt',
            'detail' => 'Legnagyobb késés: '.ShipmentDepartureDelay::duration(max($current)), 'tone' => 'danger'];
        if (!$hasDeadline && $shipment->status === 'in_transit' && $elapsed > self::LONG_TRANSIT_SECONDS
            && ($hasPending || $shipment->transitItems->isEmpty())) {
            $duration = ShipmentDepartureDelay::duration($elapsed);
            $duration = preg_replace(['/nap$/u', '/óra$/u', '/perc$/u'], ['napja', 'órája', 'perce'], $duration);
            $warnings[] = ['label' => 'Hosszú ideje úton', 'detail' => $duration.' úton', 'tone' => 'warning'];
        }
        if ($history) $warnings[] = ['label' => count($history).' igény késéssel átvéve',
            'detail' => 'Legnagyobb késés: '.ShipmentDepartureDelay::duration(max($history)), 'tone' => 'warning'];
        return $warnings;
    }

    private static function deadline(TransferIntent $intent): ?CarbonImmutable
    {
        try {
            if ($intent->requested_arrival_date !== null) {
                return BusinessTime::range($intent->requested_arrival_date, $intent->requested_arrival_date)['end'];
            }
            $stored = $intent->getAttributes()['requested_arrival_at'] ?? null;
            if (is_string($stored)) BusinessTime::date(substr($stored, 0, 10));
            return $intent->requested_arrival_at ? BusinessTime::utc($intent->requested_arrival_at) : null;
        } catch (\InvalidArgumentException $exception) {
            return null; // An unsupported historical date cannot turn a read-only list into a 500 response.
        }
    }

    private static function receiptTime(mixed $value): ?CarbonImmutable
    {
        if (!$value) return null;
        try { return $value instanceof DateTimeInterface ? BusinessTime::utc($value) : CarbonImmutable::parse($value, 'UTC'); }
        catch (\InvalidArgumentException $exception) { return null; }
    }
}
