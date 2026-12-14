@php
    $series=$flowSeries??\App\Queries\ProductAnalytics::FLOW_LABELS;
    $keys=array_values(array_filter(array_keys($series),fn($key)=>$options['flow_'.$key]));
    $peak=1;foreach($flowChart as $row)foreach($keys as $key)$peak=max($peak,$row['flows'][$key]);
    $step=max(1,(int)ceil($peak/4));
@endphp
@if(!$keys)<h2>{{ $flowTitle??'Időszaki könyvelt termékforgalom' }}</h2><p>Nincs kijelölt mozgássorozat. A forgalmi adatok ebből nem állapíthatók meg.</p>
@else
@foreach(array_chunk($flowChart,12) as $chunk)
<section class="chart-block"><h2>{{ $flowTitle??'Időszaki könyvelt termékforgalom' }}</h2><p>{{ $loop->iteration }}/{{ count(array_chunk($flowChart,12)) }}. diagramszakasz · {{ ['day'=>'Napi','week'=>'Heti','month'=>'Havi'][$analytics['grain']] }} bontás, Budapest. Mennyiség (db), nem műveletszám. {{ $chunk[0]['label'] }} – {{ $chunk[count($chunk)-1]['label'] }}.</p>
<img alt="{{ $flowTitle??'Időszaki könyvelt termékforgalom' }}" src="{{ \App\Support\ProductPdfPresentation::flow($chunk,$keys,$step) }}" style="width:100%;height:auto"><p>@foreach($keys as $key)<span class="swatch" style="background:{{ \App\Support\ProductPdfPresentation::COLORS[$key] }}"></span>{{ $series[$key] }}{{ $loop->last?'':' · ' }}@endforeach</p></section>
<table class="report-table"><thead><tr><th>Időszak</th>@foreach($keys as $key)<th>{{ $series[$key] }} (db)</th>@endforeach</tr></thead><tbody>
@foreach($chunk as $row)<tr><td>{{ $row['label'] }}</td>@foreach($keys as $key)<td class="number">{{ number_format($row['flows'][$key],0,',',' ') }}</td>@endforeach</tr>@endforeach
</tbody></table>
@endforeach
@endif
