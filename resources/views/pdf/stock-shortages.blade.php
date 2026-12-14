@extends('pdf.layout', ['documentTitle'=>'Készlethiány-kimutatás', 'scope'=>$filters['mode']==='global'?'Teljes raktárhálózat · globális termékminimumok':$scope->label()])
@section('content')
<p class="scope">{{ $filters['mode']==='local'?'Helyi készletsorminimumok':'Globális termékminimumok · minden raktár együtt' }}. A minimumvizsgálat alapja a <strong>kitárolható készlet</strong>, nem a fizikai mennyiség.</p>
@include('pdf.stock-analysis-filters')
<p class="muted">Az összesítő a keresés és elemzési hatókör állapotszűrőtől független adata. A részletes lista a kiválasztott állapotszűrőt is alkalmazza, a képernyővel azonos rendezésben, minden oldalt exportálva. Időzóna: Europe/Budapest.</p>
<p class="muted">A hiány a jelenlegi minimum és kitárolható készlet különbsége. Az úton lévő áru nem helyi készlet, a tervezett igény nem biztos beérkezés; ezeket nem vonjuk le a jelenlegi hiányból. A nem hozzáférhető vagy ismeretlen érték nem nulla.</p>
@if($options['show_summary'])
@include('pdf.summary',['metrics'=>['Minimum alatti '.($filters['mode']==='local'?'készletsorok':'termékek')=>(int)$summary[$filters['mode']]->low_count,'Kifogyott fizikai készlet'=>(int)$summary[$filters['mode']]->out_count,'Nem meghatározható elérhetőség'=>(int)$summary[$filters['mode']]->unknown_count]])
@endif
@if($options['show_details'])
@if($rows->isEmpty())<h2>Szűrt hiánylista</h2><p>Nincs a kiválasztott szűrésnek megfelelő készletprobléma.</p>
@else
<table class="report-table"><thead><tr><th style="width:27%">Termék / cikkszám / kategória</th><th>Raktár</th><th>Fizikai</th><th>Kitárolható</th><th>Minimum</th><th>Hiány</th>@if($options['show_incoming'])<th>Úton / tervezett</th>@endif @if($options['show_notes'])<th>Megjegyzés</th>@endif</tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row->product_name }}<div class="muted">{{ $row->sku }} · {{ $row->category_name ?? 'Kategória nélkül' }}</div><div class="muted">{{ $row->minimum_source }}</div><div class="muted">{{ \App\Queries\StockShortages::stateLabel($row) }}</div></td><td>{{ $row->warehouse_name }}</td>
@foreach(['physical','available','minimum','shortage'] as $key)<td>{{ \App\Support\StockQuantity::format($row->$key===null?null:(int)$row->$key) }}</td>@endforeach
@if($options['show_incoming'])<td>{{ \App\Support\StockQuantity::format($row->incoming===null?null:(int)$row->incoming) }} / {{ \App\Support\StockQuantity::format($row->planned===null?null:(int)$row->planned) }}</td>@endif @if($options['show_notes'])<td class="blank"></td>@endif</tr>
@empty<tr><td colspan="{{ 6+(int)$options['show_incoming']+(int)$options['show_notes'] }}">Nincs a kiválasztott szűrésnek megfelelő készletprobléma.</td></tr>@endforelse
</tbody></table>
@endif
@endif

@endsection
