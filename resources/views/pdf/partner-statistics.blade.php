@extends('pdf.layout',['documentTitle'=>'Partnerstatisztika','scope'=>$scope->label()])
@section('content')
@php($series=\App\Queries\PartnerAnalytics::FLOWS)
<p class="scope">Időszaki partnerforgalom: {{ $filters['date_from'] }} – {{ $filters['date_to'] }} (Europe/Budapest). Raktár: {{ $scope->warehouses->firstWhere('warehouse_id',$filters['warehouse_id'])?->warehouse_name??'Összes jogosult raktár' }}. Partner: {{ $selectedPartner?->name??'Minden partner' }}. Típus: {{ \App\Queries\PartnerAnalytics::TYPES[$filters['type']]??'Minden típus' }}.</p>
<p>Termék: {{ $selectedProduct?->product_name??'Minden termék' }} · Kategóriaág: {{ $filters['category_id']?(new \App\Support\CategoryTree($scope->categories))->path($filters['category_id']):'Összes kategória' }}.</p>
<p class="muted">A készítéskor olvasott, közös adatpillanatkép. A nyilvántartott partnerszám a partner-/típusszűrő szerinti közös törzs, archivált partnerekkel; dátum, raktár és termék nem szűkíti. A forgalom időszaki, jogosult raktári adat. A keresés, listatípus és aktivitás csak a részletes listát szűri.</p>
<p class="muted">A külső bevétel/kiadás könyvelt darabszám, nem árbevétel, nyereség vagy beszerzési költség. A visszáruk külön irányok, a bruttó forgalomból nem vonjuk le őket. Belső mozgatás és selejtezés nem partnerforgalom. A strukturált eredeti partnerkapcsolatot használjuk, nem szabad szöveges nevet. Forgalom hiánya nem jelent inaktív partnert.</p>
@if($options['show_summary'])
@include('pdf.summary',['metrics'=>['Nyilvántartott partnerek'=>$analytics['summary']['partners'],'Forgalommal rendelkező partnerek'=>$analytics['summary']['active'],...collect($series)->mapWithKeys(fn($label,$key)=>[$label=>\App\Support\StockQuantity::format($analytics['summary'][$key])])->all()]])
@endif
@if($options['show_rankings'])
@foreach(['external_in'=>'Beszállítói forgalmi rangsor','external_out'=>'Vevői forgalmi rangsor'] as $metric=>$title)
@php($rank=$all->where($metric,'>',0)->sort(fn($a,$b)=>$b[$metric]<=>$a[$metric] ?: $a['id']<=>$b['id'])->take(10))
<table class="report-table"><thead><tr><th class="section-heading"><h2>{{ $title }} · Top 10</h2><p>Legfeljebb tíz pozitív hozzájárulású partner; csökkenő mennyiség, holtversenyben partnerazonosító. Közös skála, nem százalékos megoszlás. A jelenlegi partnertípus nem írja át a mozgásirányt.</p></th></tr></thead><tbody>
@forelse($rank as $item)<tr><td><table class="bar-label"><tr><td>{{ $item['name'] }}@if($all->where('name',$item['name'])->count()>1) · #{{ $item['id'] }}@endif</td><td class="number">{{ \App\Support\StockQuantity::format($item[$metric]) }}</td></tr></table><div class="bar"><div class="bar-fill" style="width:{{ $item[$metric]*100/$rank->first()[$metric] }}%"></div></div></td></tr>@empty<tr><td>Nincs pozitív könyvelt forgalom a hatókörben.</td></tr>@endforelse
</tbody></table>
@endforeach
@endif
@if($options['show_flow'])@include('pdf.product-flow',['flowSeries'=>$series,'flowTitle'=>'Időszaki partnerforgalom'])@endif
@if($options['show_coverage'])
<h2>Partnerhez nem rendelt mozgások</h2>
@if($analytics['unassigned']===null)<p>A partner- vagy típusszűrő mellett a partner nélküli mozgások nem rendelhetők a kiválasztáshoz; nem feltételezünk nullát.</p>
@else
@php($coverage=\App\Support\PartnerCoverage::data($analytics))
<p>{{ $analytics['unassigned']['movement_count'] }} könyvelési sor. Nem része a partnerrangsoroknak vagy a diagramnak; a hiányzó partnerkapcsolat önmagában nem hiba.</p>
<table class="report-table"><thead><tr><th>Irány</th><th>Partner nélküli</th><th>Partnerhez rendelt mennyiség aránya</th></tr></thead><tbody>@foreach($series as $key=>$label)<tr><td>{{ $label }}</td><td>{{ \App\Support\StockQuantity::format((int)$analytics['unassigned'][$key]) }}</td><td>{{ $coverage[$key]['share']??($coverage[$key]['total']===null?'Nem állapítható meg':'Nem alkalmazható') }}</td></tr>@endforeach</tbody></table>
@endif
@endif
@if($options['show_details'])
<div class="table-intro"><h2>Részletes partnerforgalmi lista</h2><p>Teljes szűrt eredmény, minden listalap. Keresés: {{ $filters['search']?:'Nincs' }} · Listatípus: {{ \App\Queries\PartnerAnalytics::TYPES[$filters['list_type']]??'Minden típus' }} · Aktivitás: {{ ['all'=>'Minden partner','with'=>'Forgalommal','without'=>'Forgalom nélkül'][$filters['activity']] }}.</p><p>Rendezés: @foreach(\App\Support\ListingSort::levels($filters,\App\Http\Controllers\PartnerAnalysisController::SORTS,'external_out','desc') as $level){{ \App\Http\Controllers\PartnerAnalysisController::SORTS[$level['field']] }} {{ $level['direction']==='desc'?'csökkenő':'növekvő' }}{{ $loop->last?'':' / ' }}@endforeach; holtversenyben azonosító.</p></div>
@if($detailRows->isEmpty())<p>Nincs a részletes szűrésnek megfelelő partner.</p>
@else
<table class="report-table"><thead><tr><th style="width:30%">Partner / típus</th>@foreach($series as $label)<th>{{ $label }}</th>@endforeach<th>Könyvelési sorok / termékfajták</th></tr></thead><tbody>
@foreach($detailRows as $item)<tr><td>{{ $item['name'] }} · #{{ $item['id'] }}<div class="muted">{{ \App\Queries\PartnerAnalytics::TYPES[$item['type']] }}{{ $item['archived']?' · Archivált':'' }}</div></td>@foreach($series as $key=>$label)<td class="number">{{ \App\Support\StockQuantity::format($item[$key]) }}</td>@endforeach<td>{{ $item['movement_count'] }} / {{ $item['product_count'] }}</td></tr>@endforeach
</tbody></table>
@endif
@endif
@endsection
