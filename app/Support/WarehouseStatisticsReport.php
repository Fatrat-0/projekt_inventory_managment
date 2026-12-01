<?php

namespace App\Support;

use App\Models\WarehouseLocation;
use Illuminate\Support\Collection;

class WarehouseStatisticsReport
{
    public const CAPACITY_NOTE = 'A kapacitás az aktív tárhelyek összesített adata. A lefoglalt részhez már célhelyre rendelt, úton lévő tételek tartoznak.';

    public readonly array $charts;
    public readonly array $counters;

    public function __construct(Collection $rows, bool $singleWarehouse)
    {
        $assigned = (int) $rows->sum('assigned_units');
        $quarantined = (int) $rows->sum('quarantined_units');
        $staged = (int) $rows->sum('staged_units');
        $pending = (int) $rows->sum('pending_units');
        $stock = [$assigned, (int) $rows->sum('loose_units'), $quarantined];
        $stockLegend = ['Tárhelyen', 'Szabadon álló, nem elkülönített', 'Elkülönítve'];
        $stockColors = ['#4f46e5', '#0ea5e9', '#f59e0b'];
        if ($staged > 0) {
            $stock[] = $staged;
            $stockLegend[] = 'Összekészítve';
            $stockColors[] = '#64748b';
        }
        if ($pending > 0) {
            $stock[] = $pending;
            $stockLegend[] = 'Betárolásra vár';
            $stockColors[] = '#0d9488';
        }

        $this->charts = [
            'weight' => self::capacity($rows, $singleWarehouse, 'weight', 'Terhelési kapacitás', 'kg',
                'Aktív tárhelyek teherbírása', 'Nincs aktív tárhelyhez beállított terhelési kapacitás.'),
            'pallets' => self::capacity($rows, $singleWarehouse, 'slots', 'Raklapférőhely', 'hely',
                'Aktív raklaphelyek férőhelyei', 'Nincs aktív raklaphely.'),
            'stock' => [
                'title' => 'Helyi készlet összetétele', 'subtitle' => 'Tárolási állapot; a forrásfoglalás ezen belüli részhalmaz, nem külön készlet.',
                'parts' => $rows->sum('unknown_count') > 0 ? [] : $stock, 'total' => $rows->sum('unknown_count') > 0 ? 0 : array_sum($stock), 'unit' => 'db',
                'empty' => $rows->sum('unknown_count') > 0 ? 'A tárolási bontás nem állapítható meg. Ellenőrizd az eltérő készletadatokat.' : 'Nincs fizikai készlet.',
                'value' => self::format(array_sum($stock), 'db'), 'valueLabel' => 'Fizikai készlet',
                'legend' => $stockLegend, 'colors' => $stockColors,
                'physical_total' => (int) $rows->sum('physical_units'),
            ],
        ];
        $this->counters = collect(['location_count' => 'Aktív tárhely', 'incoming_count' => 'Beérkező átmozgatási tétel', 'outgoing_count' => 'Kimenő átmozgatási tétel'])
            ->map(fn ($label, $key) => ['label' => $label, 'value' => number_format($rows->sum($key), 0, ',', ' ')])->all();
    }

    private static function capacity(Collection $rows, bool $singleWarehouse, string $metric, string $title, string $unit, string $subtitle, string $empty): array
    {
        $used = (int) $rows->sum('occupied_'.$metric);
        $reserved = (int) $rows->sum('reserved_'.$metric);
        $limit = 'max_'.$metric;
        $affected = $rows->where('open_load_discrepancy', 1);
        $regular = $rows->diff($affected);
        $free = max(0, (int) $regular->sum($limit) - (int) $regular->sum('occupied_'.$metric) - (int) $regular->sum('reserved_'.$metric))
            + (int) $affected->sum('usable_free_'.$metric);
        $parts = [$used, $reserved, $free];
        $total = array_sum($parts);
        $share = $total > 0 ? 100 * ($used + $reserved) / $total : 0;

        return [
            'title' => $title, 'unit' => $unit, 'empty' => $empty, 'parts' => $parts, 'total' => $total,
            'subtitle' => $singleWarehouse ? $subtitle : $rows->where($limit, '>', 0)->count().' / '.$rows->count().' raktár adatai',
            'value' => rtrim(rtrim(number_format($share, 1, ',', ''), '0'), ',').'%', 'valueLabel' => 'Használt + lefoglalt',
            'legend' => ['Használt', 'Lefoglalt', 'Szabad'], 'colors' => ['#4f46e5', '#f59e0b', '#10b981'],
            // Screen presentation metadata; the existing parts, totals and capacity calculations stay unchanged.
            'capacity' => ['configured' => (int) $rows->sum($limit), 'known' => $rows->filter(fn ($row) => $row->$limit !== null)->count(),
                'warehouses' => $rows->count(), 'restricted' => $affected->isNotEmpty(),
                'overloaded' => $rows->contains(fn ($row) => $row->$limit !== null && (int) $row->{'occupied_'.$metric} + (int) $row->{'reserved_'.$metric} > (int) $row->$limit)],
        ];
    }

    public static function format(int $value, string $unit): string
    {
        return ($unit === 'kg' ? WarehouseLocation::formatWeight($value) : number_format($value, 0, ',', ' ')).' '.$unit;
    }
}
