@extends('pdf.layout', ['documentTitle'=>'Kategóriastatisztika', 'scope'=>$warehouseName.' · '.($analytics['selected']?->path ?? 'Összes kategória')])
@section('content')
@if($options['show_summary'])
@include('pdf.summary', ['criticalLabels'=>['Minimum alatti kategóriák'], 'metrics'=>['Fizikai készlet'=>\App\Support\StockQuantity::format($analytics['summary']['physical']), 'Kitárolható készlet'=>\App\Support\StockQuantity::format($analytics['summary']['available']), 'Úton lévő készlet'=>\App\Support\StockQuantity::format($analytics['summary']['transit']), ...((($scopeMode ?? 'network')==='network' || ($readAccess?->admin() ?? true)) ? ['Minimum alatti kategóriák'=>$analytics['low']->count()] : []), ...(($readAccess?->values() ?? true) ? ['Fizikai készletérték'=>\App\Support\StockValue::format($analytics['summary']['stock_value']).' Ft'] : [])]])
@endif
<p class="muted">{{ ($scopeMode ?? 'network') === 'network' ? 'A kategóriaminimum a teljes hálózati készletre vonatkozik.' : 'Helyi mennyiségi nézet: a globális kategóriaminimum itt nem értékelhető.' }} A szülő és a gyermek készlete átfed: soraikat nem szabad összeadni. A hiányokat nem összegezzük. @if($readAccess?->values() ?? true)A fizikai készletérték a jelenlegi egységárakon alapul.@endif</p>
@if($analytics['hierarchyIssue'])<p class="warning">Hibás kategóriahierarchia: egyes részfamutatók és hiányjelzések nem állapíthatók meg megbízhatóan. Ellenőrizd a kategóriák szülőkapcsolatát.</p>
@endif
@if($options['show_composition'])
@include('pdf.chart', ['chart'=>$analytics['composition'], 'key'=>'stock'])
@endif
@if($options['show_distribution'])
@include('pdf.distribution', ['bars'=>$analytics[$options['distribution_group'] === 'category' ? 'categoryBars' : 'warehouseBars'], 'metric'=>$options['distribution_metric'], 'groupName'=>$options['distribution_group'] === 'category' ? 'Kategóriák' : 'Raktárak', 'hierarchyIssue'=>$options['distribution_group'] === 'category' && $analytics['hierarchyIssue']])
@endif
@if($options['show_alerts'])
@include('pdf.category-minimums', ['minimumRows'=>$analytics['minimumRows']->filter(fn($row)=>in_array($row->stock_status,['low','unknown'],true) || $row->low_descendant_count > 0), 'minimumTitle'=>'Figyelmet igénylő kategóriák', 'minimumDescription'=>'Saját minimumuk alatti, hiányos leszármazottal rendelkező vagy ismeretlen állapotú kategóriák. Ezért a sorok száma eltérhet a minimum alatti kategóriák számától.', 'minimumEmpty'=>'Nincs figyelmet igénylő kategória.'])
@endif
@if($options['show_minimums'])
@include('pdf.category-minimums', ['minimumRows'=>$analytics['minimumRows'], 'minimumTitle'=>'Minimumteljesülés minden kategóriánál', 'minimumEmpty'=>'Nincs megjeleníthető kategória.'])
@endif
@if($options['show_details'])
@include('pdf.category-details')
@endif
@endsection
