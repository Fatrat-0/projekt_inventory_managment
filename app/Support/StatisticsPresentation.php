<?php

namespace App\Support;

use Brick\Math\{BigDecimal, RoundingMode};

/** Display-only ratios and chart safety states; never changes stock or usable capacity. */
class StatisticsPresentation
{
    public static function percentage(int|string|null $amount, int|string|null $total): string
    {
        if ($amount === null || $total === null || BigDecimal::of($total)->isLessThanOrEqualTo(0) || BigDecimal::of($amount)->isNegative()) return 'Nem állapítható meg';
        if (BigDecimal::of($amount)->isZero()) return '0%';
        $percent = BigDecimal::of($amount)->multipliedBy(100)->dividedBy($total, 6, RoundingMode::HALF_UP);
        if ($percent->isLessThan('0.005')) return '<0,01%';
        $scale = $percent->isLessThan('0.1') ? 2 : 1;
        return str_replace('.', ',', (string) $percent->toScale($scale, RoundingMode::HALF_UP)).'%';
    }

    public static function chart(array $chart, string $key): array
    {
        $result = ['draw' => $chart['total'] > 0, 'value' => $chart['value'], 'note' => null, 'state' => 'ok', 'denominator' => $chart['total']];
        if ($key === 'stock') {
            $known = $chart['parts'] !== [] && !in_array(null, $chart['parts'], true) && min($chart['parts']) >= 0
                && array_sum($chart['parts']) === ($chart['physical_total'] ?? $chart['total']);
            if (!$known) return array_replace($result, ['draw'=>false, 'value'=>'Nem állapítható meg', 'state'=>'unknown', 'note'=>$chart['empty']]);
            if ($chart['total'] === 0) return array_replace($result, ['draw'=>false, 'value'=>'0 db', 'state'=>'empty', 'note'=>$chart['empty']]);
            return $result;
        }
        $capacity = $chart['capacity'] ?? ['configured'=>0, 'known'=>0, 'warehouses'=>1, 'restricted'=>false];
        $configured = $capacity['configured'];
        $load = $chart['parts'][0] + $chart['parts'][1];
        $result['denominator'] = $configured;
        $result['value'] = self::percentage($load, $configured);
        if ($capacity['overloaded'] ?? false) return array_replace($result, ['draw'=>false,'state'=>'overloaded',
            'value'=>$capacity['known'] < $capacity['warehouses'] ? 'Nem állapítható meg' : $result['value'],
            'note'=>'Kapacitástúllépés legalább egy raktárban. Más raktár szabad helye ezt nem teszi használhatóvá; ellenőrizd a helyi adatokat.']);
        if ($capacity['known'] < $capacity['warehouses']) return array_replace($result,
            ['draw'=>false,'value'=>'Nem állapítható meg','state'=>'unknown','note'=>($capacity['known'] === 0 ? $chart['empty'].' ' : '').'Hiányzó kapacitásadat: '.$capacity['known'].' / '.$capacity['warehouses'].' raktár ismert. A részadatok nem teljes hálózati kapacitást jelentenek.']);
        if ($load > $configured) return array_replace($result, ['draw'=>false,'state'=>'overloaded','note'=>'Kapacitástúllépés: a használt és lefoglalt mennyiség meghaladja a megadott kapacitást. Nincs szabadon felhasználható többlet.']);
        if ($configured === 0) return array_replace($result, ['draw'=>false,'value'=>'Nincs kapacitás','state'=>'empty','note'=>$chart['empty']]);
        if ($capacity['restricted']) return array_replace($result, ['draw'=>false,'state'=>'restricted','note'=>'Terhelésellenőrzés miatti korlátozás aktív. A jelzett szabad kapacitás a ténylegesen használható érték.']);
        return $result;
    }
}
