<?php

namespace App\Support;

use Brick\Math\BigDecimal;

/** Presentation of already calculated metrics; no availability or capacity business rules here. */
class StockStatisticsCharts
{
    public static function composition(array $metrics): array
    {
        $parts = array_map(fn ($key) => $metrics[$key], ['assigned','loose','quarantined','staged','pending']);
        $known = !in_array(null, $parts, true) && $metrics['physical'] !== null
            && min($parts) >= 0 && array_sum($parts) === $metrics['physical'];
        return ['title' => 'Fizikai készlet összetétele', 'subtitle' => 'A foglalás meglévő készlet részhalmaza, nem külön szelet.',
            'total' => $known ? $metrics['physical'] : 0, 'parts' => $known ? $parts : [], 'unit' => 'db',
            'value' => StockQuantity::format($metrics['physical']), 'valueLabel' => 'Fizikai készlet',
            'legend' => ['Tárhelyen', 'Szabadon álló, nem elkülönített', 'Elkülönítve', 'Összekészítve', 'Betárolásra vár'],
            'colors' => ['#4f46e5','#0ea5e9','#f59e0b','#64748b','#0d9488'],
            'empty' => $known ? 'Nincs fizikai készlet.' : 'A tárolási bontás nem állapítható meg. Ellenőrizd az eltérő készletadatokat.'];
    }

    public static function bars(array $items, array $metrics = ['physical','available','stock_value']): array
    {
        if (BusinessReadAccess::current() && !BusinessReadAccess::current()->values()) $metrics = array_values(array_diff($metrics, ['stock_value']));
        foreach ($metrics as $metric) {
            $known = !collect($items)->contains(fn ($item) => $item['metrics'][$metric] === null);
            $maximum = BigDecimal::zero();
            foreach ($items as $item) if ($item['metrics'][$metric] !== null) $maximum = $maximum->isGreaterThan($item['metrics'][$metric]) ? $maximum : BigDecimal::of($item['metrics'][$metric]);
            foreach ($items as &$item) {
                $value = $item['metrics'][$metric];
                $item['display'][$metric] = $value === null ? 'Nem állapítható meg' : ($metric === 'stock_value' ? StockValue::format($value).' Ft' : StockQuantity::format((int) $value));
                // Conversion to pixels is presentation only, after exact money comparison and arithmetic.
                $item['width'][$metric] = $known && !$maximum->isZero() ? (string) BigDecimal::of($value)->multipliedBy(100)->dividedBy($maximum, 3, \Brick\Math\RoundingMode::HALF_UP) : '0';
                $item['known'][$metric] = $known;
            }
            unset($item);
        }
        return $items;
    }
}
