<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Document preferences are deliberately independent of listing field preferences. */
class ReportPdfOptions
{
    public const SECTIONS = [
        'stock' => ['show_category' => 'Kategória', 'show_summary' => 'Összesítők', 'show_value' => 'Fizikai készletérték'],
        'category' => ['show_summary' => 'Fő mutatók', 'show_composition' => 'Fizikai készlet összetétele', 'show_distribution' => 'Készletmegoszlás', 'show_alerts' => 'Figyelmet igénylő kategóriák', 'show_minimums' => 'Minimumteljesülés minden kategóriánál', 'show_details' => 'Részletes kategóriaelemzés', 'show_transit' => 'Úton lévő készlet a részletes listában'],
        'worksheet' => ['show_notes' => 'Megjegyzési és ellenőrzési terület', 'show_signatures' => 'Aláírási mezők'],
        'manifest' => ['show_notes' => 'Megjegyzések', 'show_signatures' => 'Aláírási mezők'],
        'quality' => ['show_notes' => 'Döntések indoklása'],
        'intents' => ['show_notes'=>'Igények megjegyzései'],
    ];

    public static function defaults(string $type): array
    {
        $options = ['orientation' => in_array($type, ['stock', 'category', 'intents'], true) ? 'landscape' : 'portrait', 'document_title' => '']
            + array_fill_keys(array_keys(self::SECTIONS[$type]), true)
            + ($type === 'category' ? ['distribution_metric' => 'available', 'distribution_group' => 'category'] : []);
        if ($type === 'category') { $options['show_minimums'] = false; $options['show_transit'] = false; }
        return $options;
    }

    public static function fromRequest(Request $request, string $type): array
    {
        $defaults = self::defaults($type);
        $rules = ['preview' => 'nullable|boolean', 'orientation' => 'nullable|in:portrait,landscape', 'document_title' => 'nullable|string|max:120'];
        foreach (self::SECTIONS[$type] as $key => $label) $rules[$key] = 'sometimes|boolean';
        if ($type === 'category') $rules += ['distribution_metric' => 'nullable|in:physical,available,stock_value', 'distribution_group' => 'nullable|in:category,warehouse', 'show_charts'=>'sometimes|boolean'];
        $valid = $request->validate($rules, ['document_title.*' => 'A dokumentum címe legfeljebb 120 karakter lehet.', 'orientation.*' => 'Válassz álló vagy fekvő A4-es tájolást.']);
        $options = array_replace($defaults, array_filter($valid, fn ($value) => $value !== null));
        if ($type === 'category') {
            foreach (['show_composition','show_distribution'] as $key) if (!array_key_exists($key, $valid) && array_key_exists('show_charts', $valid)) $options[$key] = $valid['show_charts'];
            self::assertContent($options, self::contentBlocks($type));
        }
        if ($access=BusinessReadAccess::current()) {
            $access->assertSorts($request);
            if (!$access->values()) $options['show_value']=false;
            if ($type==='category' && !request()->attributes->get('business-read-network') && !$access->admin()) { $options['show_alerts']=false; $options['show_minimums']=false; }
        }
        return $options;
    }

    public static function contentBlocks(string $type): array
    {
        return $type === 'category' ? ['show_summary','show_composition','show_distribution','show_alerts','show_minimums','show_details'] : [];
    }

    public static function assertContent(array $options, array $blocks): void
    {
        if (!collect($blocks)->contains(fn ($key) => (bool) ($options[$key] ?? false))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sections'=>'Legalább egy tartalmi blokkot kapcsolj be.']);
        }
    }
}
