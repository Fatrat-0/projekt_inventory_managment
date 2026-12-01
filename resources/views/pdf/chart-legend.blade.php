@if($chart['parts'])
<table class="legend"><tbody>
@foreach($chart['parts'] as $i=>$amount)
<tr><td><span class="swatch" style="background:{{ $chart['colors'][$i] }}"></span>{{ $chart['legend'][$i] }}</td>
<td class="amount">{{ $presentation['state'] === 'unknown' && ($key ?? 'stock') !== 'stock' && $i === 2 ? 'Nem állapítható meg' : \App\Support\WarehouseStatisticsReport::format($amount, $chart['unit']) }}</td>
<td class="percent">{{ $presentation['state'] === 'unknown' ? 'Nem állapítható meg' : \App\Support\StatisticsPresentation::percentage($amount, $presentation['denominator']) }}</td></tr>
@endforeach
</tbody></table>
@endif
@if(($key ?? 'stock') !== 'stock')
<p class="muted">{{ $presentation['state'] === 'unknown' ? 'Ismert kapacitásrészadat' : 'Megadott kapacitás' }}: {{ $chart['capacity']['known'] === 0 ? 'Nem állapítható meg' : \App\Support\WarehouseStatisticsReport::format($presentation['denominator'], $chart['unit']) }} · {{ $chart['capacity']['known'] }} / {{ $chart['capacity']['warehouses'] }} raktár ismert</p>
@endif
