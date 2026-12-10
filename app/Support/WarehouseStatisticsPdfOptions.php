<?php

namespace App\Support;

use App\Queries\WarehouseStatistics;
use Illuminate\Http\Request;

class WarehouseStatisticsPdfOptions
{
    public const SECTIONS = [
        'show_weight' => 'Terhelési kapacitás',
        'show_pallets' => 'Raklapférőhely',
        'show_stock' => 'Helyi készlet összetétele',
        'show_counters' => 'Tárhely- és átmozgatási számlálók',
        'show_notes' => 'Magyarázatok és lefedettség',
        'show_summary' => 'Fizikai, kitárolható készlet és készletérték',
        'show_distribution' => 'Raktárankénti készletmegoszlás',
    ];

    public static function defaults(): array
    {
        return ['orientation' => 'portrait', 'document_title'=>'', 'distribution_metric'=>'available'] + array_fill_keys(array_keys(self::SECTIONS), true);
    }

    public static function fromRequest(Request $request): array
    {
        BusinessReadAccess::current()?->assertSorts($request);
        $rules = ['preview' => 'nullable|boolean', 'orientation' => 'nullable|in:portrait,landscape', 'warehouse_id' => WarehouseStatistics::WAREHOUSE_FILTER];
        $rules += ['document_title'=>'nullable|string|max:120', 'distribution_metric'=>'nullable|in:physical,available,stock_value'];
        $data = $request->validate($rules + array_fill_keys(array_keys(self::SECTIONS), 'sometimes|boolean'));
        foreach (self::SECTIONS as $key => $label) $data[$key] = $request->boolean($key, true);

        $options = array_replace(self::defaults(), array_filter($data, fn ($value) => $value !== null));
        ReportPdfOptions::assertContent($options, self::contentBlocks());
        return $options;
    }

    public static function contentBlocks(): array { return ['show_summary','show_weight','show_pallets','show_stock','show_counters','show_distribution']; }
}
