@extends('pdf.layout', ['documentTitle'=>'Készletstatisztika', 'scope'=>$scope->label()])
@section('content')
<p class="scope">Kategóriaág: {{ $scope->filters['category_id'] ? (new \App\Support\CategoryTree($scope->categories))->path($scope->filters['category_id']) : 'Összes kategória' }} · Termék: {{ $product ? $product->product_name.' · '.$product->sku : 'Összes termék' }}.</p>
<p class="muted">A készítéskor olvasott aktuális adatok, közös adatbázis-pillanatképből; ez nem megőrzött történeti riport. Időzóna: Europe/Budapest.</p>
@if($options['show_summary'])
@include('pdf.summary', ['metrics'=>['Fizikai készlet'=>\App\Support\StockQuantity::format($analytics['summary']['physical']), 'Kitárolható készlet'=>\App\Support\StockQuantity::format($analytics['summary']['available']), 'Közvetlenül kiadható készlet'=>\App\Support\StockQuantity::format($analytics['summary']['direct']), 'Látható úton lévő készlet'=>\App\Support\StockQuantity::format($analytics['summary']['transit']), 'Készletsorral rendelkező termékfajták'=>$analytics['summary']['products_count'], ...($analytics['summary']['network']!==null ? ['Fizikai és úton lévő együtt'=>\App\Support\StockQuantity::format($analytics['summary']['network'])] : []), ...($scope->values() && $options['show_value'] ? ['Fizikai készletérték'=>\App\Support\StockValue::format($analytics['summary']['stock_value']).' Ft'] : [])]])
@endif
@if($options['show_states'])
<h2>Készletelérhetőség és állapotok</h2>
<p>A közvetlenül kiadható készlet a kitárolható mennyiség része. A foglalások és az alábbi állapotok részben átfednek; összegük nem a fizikai készlet.</p>
<table class="report-table"><thead><tr><th>Állapot</th><th>Mennyiség</th></tr></thead><tbody>
@foreach(['reserved'=>'Lefoglalt','staged'=>'Összekészített','quarantined'=>'Elkülönített','pending'=>'Betárolásra vár','inactive'=>'Inaktív tárhelyen','incoming'=>'Látható beérkező úton lévő','outgoing'=>'Látható kimenő úton lévő'] as $key=>$label)
<tr><td>{{ $label }}</td><td>{{ \App\Support\StockQuantity::format($analytics['summary'][$key]) }}</td></tr>
@endforeach
</tbody></table><p class="muted">A kimenő áru már nem forrásraktári fizikai készlet. A tranzit a fuvarjogosultság szerint látható, és nem garantált beérkezés.</p>
@endif
@if(!$analytics['summary']['rows_count'])<p>Nincs készletsor a kiválasztott elemzési hatókörben.</p>@endif
@if($options['show_composition'])@include('pdf.chart',['chart'=>$analytics['composition'],'key'=>'stock'])@endif
@if($options['show_distribution'])
@if($scope->network() && $options['distribution_group']==='warehouse')
<section class="keep"><h2>Teljes raktárhálózat összesített értéke</h2><p>{{ \App\Queries\StockAnalytics::METRICS[$options['distribution_metric']] }}: <strong>{{ $analytics['warehouseBars'][0]['display'][$options['distribution_metric']] ?? 'Nem állapítható meg' }}</strong></p><p class="muted">Ez egyetlen hálózati összeg, nem raktárankénti megoszlás.</p></section>
@else
@include('pdf.distribution',['bars'=>$analytics[$options['distribution_group']==='category'?'categoryBars':'warehouseBars'],'metric'=>$options['distribution_metric'],'groupName'=>$options['distribution_group']==='category'?'Kategóriaágak':'Raktárak','hierarchyIssue'=>$options['distribution_group']==='category' && $analytics['hierarchyIssue']])
@endif
@endif
@if($scope->network())<p class="muted">Hálózati összesítés: idegen raktári készletsorok exportja nem érhető el.</p>@endif
@if($options['show_details'])
<h2>Részletes helyi készletsorok</h2><p class="muted">A teljes elemzési hatókör; raktárnév, terméknév és készletsor-azonosító szerint rendezve. Nem lapozott export.</p>
<table class="report-table"><thead><tr><th style="width:36%">Termék / cikkszám</th><th>Raktár</th><th>Fizikai</th><th>Kitárolható</th><th>Közvetlenül kiadható</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row->product_name }}<div class="muted">{{ $row->sku }}</div></td><td>{{ $row->warehouse_name }}</td><td>{{ \App\Support\StockQuantity::format((int)$row->quantity) }}</td><td>{{ \App\Support\StockQuantity::format($row->pickable_quantity===null?null:(int)$row->pickable_quantity) }}</td><td>{{ \App\Support\StockQuantity::format($row->direct_issue_quantity===null?null:(int)$row->direct_issue_quantity) }}</td></tr>@empty<tr><td colspan="5">Nincs készletsor ebben a hatókörben.</td></tr>@endforelse
</tbody></table>
@endif
@endsection
