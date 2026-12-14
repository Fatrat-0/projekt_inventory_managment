<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Document preferences are deliberately independent of listing field preferences. */
class ReportPdfOptions
{
    public const PRODUCT_SECTIONS = ['show_summary'=>'Fő termékmutatók','show_value'=>'Készletérték megjelenítése','show_rankings'=>'Termékrangsorok (Top 10)','show_flow'=>'Időszaki könyvelt termékforgalom','flow_external_in'=>'Külső bevételezés','flow_external_out'=>'Külső kiadás','flow_return_in'=>'Bejövő visszáru','flow_return_out'=>'Kimenő visszáru','flow_internal_in'=>'Belső átvétel','flow_internal_out'=>'Belső feladás','flow_scrap'=>'Selejtezés','show_abc'=>'ABC-elemzés','show_abc_chart'=>'ABC-diagram','show_abc_details'=>'Részletes ABC-besorolás','show_details'=>'Részletes terméklista'];
    public const SECTIONS = [
        'partner-statistics'=>['show_summary'=>'Fő partnermutatók','show_rankings'=>'Partnerrangsorok (Top 10)','show_flow'=>'Időszaki partnerforgalom','flow_external_in'=>'Külső bevételezés','flow_external_out'=>'Külső kiadás','flow_return_in'=>'Bejövő visszáru','flow_return_out'=>'Kimenő visszáru','show_coverage'=>'Partnerhez nem rendelt mozgások','show_details'=>'Részletes partnerforgalmi lista'],
        'product-statistics'=>self::PRODUCT_SECTIONS,
        'product-abc'=>self::PRODUCT_SECTIONS,
        'stock-statistics' => ['show_summary'=>'Fő készletmutatók', 'show_states'=>'Készletelérhetőség és állapotok', 'show_composition'=>'Fizikai készlet összetétele', 'show_distribution'=>'Készletmegoszlás', 'show_details'=>'Részletes helyi készletsorok', 'show_value'=>'Készletérték megjelenítése'],
        'stock-shortages' => ['show_summary'=>'Összesítők', 'show_details'=>'Szűrt hiánylista', 'show_incoming'=>'Úton lévő és tervezett utánpótlás', 'show_notes'=>'Üres megjegyzési oszlop'],
        'replenishment' => ['show_summary'=>'Célraktári készlet és hiány', 'show_sources'=>'Forrásraktári lehetőségek', 'show_ongoing'=>'Megtekinthető folyamatban lévő igények', 'show_notes'=>'Üres megjegyzési oszlop'],
        'stock' => ['show_category' => 'Kategória', 'show_summary' => 'Összesítők', 'show_value' => 'Fizikai készletérték'],
        'category' => ['show_summary' => 'Fő mutatók', 'show_composition' => 'Fizikai készlet összetétele', 'show_distribution' => 'Készletmegoszlás', 'show_alerts' => 'Figyelmet igénylő kategóriák', 'show_minimums' => 'Minimumteljesülés minden kategóriánál', 'show_details' => 'Részletes kategóriaelemzés', 'show_transit' => 'Úton lévő készlet a részletes listában'],
        'worksheet' => ['show_notes' => 'Megjegyzési és ellenőrzési terület', 'show_signatures' => 'Aláírási mezők'],
        'manifest' => ['show_notes' => 'Megjegyzések', 'show_signatures' => 'Aláírási mezők'],
        'quality' => ['show_notes' => 'Döntések indoklása'],
        'intents' => ['show_notes'=>'Igények megjegyzései'],
    ];

    /** Presentation dependencies only; hidden choices are retained by the client. */
    public static function dependencies(string $type): array
    {
        return match($type) {
            'partner-statistics'=>array_fill_keys(['flow_external_in','flow_external_out','flow_return_in','flow_return_out'],'show_flow'),
            'product-statistics','product-abc'=>['show_value'=>'show_summary',...array_fill_keys(array_map(fn($key)=>'flow_'.$key,array_keys(\App\Queries\ProductAnalytics::FLOW_LABELS)),'show_flow'),'show_abc_chart'=>'show_abc','show_abc_details'=>'show_abc'],
            'category'=>['show_transit'=>'show_details'],
            'stock-statistics'=>['show_value'=>'show_summary'],
            'stock-shortages'=>['show_incoming'=>'show_details','show_notes'=>'show_details'],
            'replenishment'=>['show_notes'=>'show_sources'],
            default=>[],
        };
    }

    public static function defaults(string $type): array
    {
        $options = ['orientation' => in_array($type, ['stock', 'category', 'intents', 'stock-shortages'], true) ? 'landscape' : 'portrait', 'document_title' => '']
            + array_fill_keys(array_keys(self::SECTIONS[$type]), true)
            + ($type === 'category' ? ['distribution_metric' => 'available', 'distribution_group' => 'category'] : []);
        if ($type === 'category') { $options['show_minimums'] = false; $options['show_transit'] = false; }
        if ($type === 'stock-statistics') { $options += ['distribution_metric'=>'available','distribution_group'=>'warehouse']; $options['show_details']=false; }
        if (in_array($type,['stock-shortages','replenishment'],true)) $options['show_notes']=false;
        if (in_array($type,['product-statistics','product-abc'],true)) {
            $options['show_details']=$options['show_abc_details']=$options['show_flow']=false;
            $options['show_abc']=$type==='product-abc';
            foreach(array_keys(\App\Queries\ProductAnalytics::FLOW_LABELS) as $key) $options['flow_'.$key]=in_array($key,['external_in','external_out'],true);
            if($type==='product-abc') $options['show_summary']=$options['show_rankings']=$options['show_flow']=false;
        }
        if($type==='partner-statistics') { $options['show_flow']=$options['show_details']=$options['show_coverage']=false; $options['flow_return_in']=$options['flow_return_out']=false; $options['partner_report']=true; }
        return $options;
    }

    public static function fromRequest(Request $request, string $type): array
    {
        $defaults = self::defaults($type);
        $rules = ['preview' => 'nullable|boolean', 'orientation' => 'nullable|in:portrait,landscape', 'document_title' => 'nullable|string|max:120'];
        foreach (self::SECTIONS[$type] as $key => $label) $rules[$key] = 'sometimes|boolean';
        if ($type === 'category') $rules += ['distribution_metric' => 'nullable|in:physical,available,stock_value', 'distribution_group' => 'nullable|in:category,warehouse', 'show_charts'=>'sometimes|boolean'];
        if ($type === 'stock-statistics') $rules += ['distribution_metric'=>'nullable|in:physical,available,direct,stock_value','distribution_group'=>'nullable|in:category,warehouse'];
        $valid = $request->validate($rules, ['document_title.*' => 'A dokumentum címe legfeljebb 120 karakter lehet.', 'orientation.*' => 'Válassz álló vagy fekvő A4-es tájolást.', 'distribution_metric.*'=>'Válassz érvényes készletmutatót.', 'distribution_group.*'=>'Válassz raktár vagy kategória szerinti csoportosítást.', '*.boolean'=>'A megjelenítési kapcsoló értéke csak igen vagy nem lehet.']);
        $options = array_replace($defaults, array_filter($valid, fn ($value) => $value !== null));
        if ($type === 'category') {
            foreach (['show_composition','show_distribution'] as $key) if (!array_key_exists($key, $valid) && array_key_exists('show_charts', $valid)) $options[$key] = $valid['show_charts'];
            self::assertContent($options, self::contentBlocks($type));
        }
        if ($access=BusinessReadAccess::current()) {
            $access->assertSorts($request);
            if (!$access->values()) $options['show_value']=false;
            if (!$access->values() && in_array($type,['product-statistics','product-abc'],true)) $options['show_abc']=false;
            if ($type==='category' && !request()->attributes->get('business-read-network') && !$access->admin()) { $options['show_alerts']=false; $options['show_minimums']=false; }
        }
        if ($type==='stock-statistics' && !$request->filled('distribution_group')) $options['distribution_group']=$request->input('group') ?? ($request->attributes->get('business-read-network')?'category':'warehouse');
        foreach(self::dependencies($type) as $child=>$parent) if(!($options[$parent] ?? false)) $options[$child]=false;
        if ($type === 'stock-statistics' && $request->attributes->get('business-read-network')) $options['show_details']=false;
        if (in_array($type,['stock-statistics','stock-shortages','replenishment','product-statistics','product-abc','partner-statistics'],true)) self::assertContent($options,self::contentBlocks($type));
        return $options;
    }

    public static function contentBlocks(string $type): array
    {
        return match($type) {
            'partner-statistics'=>['show_summary','show_rankings','show_flow','show_coverage','show_details'],
            'product-statistics','product-abc'=>['show_summary','show_rankings','show_flow','show_abc','show_details'],
            'category'=>['show_summary','show_composition','show_distribution','show_alerts','show_minimums','show_details'],
            'stock-statistics'=>['show_summary','show_states','show_composition','show_distribution','show_details'],
            'stock-shortages'=>['show_summary','show_details'],
            'replenishment'=>['show_summary','show_sources','show_ongoing'],
            default=>[],
        };
    }

    public static function assertContent(array $options, array $blocks): void
    {
        if (!collect($blocks)->contains(fn ($key) => (bool) ($options[$key] ?? false))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sections'=>'Legalább egy tartalmi blokkot kapcsolj be.']);
        }
    }
}
