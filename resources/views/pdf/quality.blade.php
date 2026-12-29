@extends('pdf.layout', ['documentTitle'=>'Minősítési kimutatás'])
@section('content')
<div class="scope">{{ implode(' | ', $filterInfo) ?: 'Nyitott minősítések' }}</div>
<table><thead><tr><th>Visszáru / termék / raktár</th><th>Eredeti elkülönített</th><th>Elbírált</th><th>Hátralévő</th><th>Tényleges döntések</th></tr></thead><tbody>
@forelse($returns as $return)<tr><td>{{ $return->movement_number }}<br>{{ $return->product->product_name }} · {{ $return->product->sku }}<br>{{ $return->warehouse->warehouse_name }}</td><td>{{ \App\Support\StockQuantity::format($return->quarantined_quantity) }}</td><td>{{ \App\Support\StockQuantity::format($return->released_quantity + $return->scrapped_quantity) }}</td><td>{{ \App\Support\StockQuantity::format($return->remaining_quantity) }}</td><td>
@if($return->qualityActions->isEmpty())Még nincs minősítési döntés.
@else<p>Felszabadítás: {{ \App\Support\StockQuantity::format($return->released_quantity) }}</p><p>Selejtezés: {{ \App\Support\StockQuantity::format($return->scrapped_quantity) }}</p>
@endif</td></tr>
@empty<tr><td colspan="5">Nincs a szűrésnek megfelelő minősítés.</td></tr>
@endforelse
</tbody></table>
@if($options['show_notes'])
@foreach($returns as $return)
@foreach($return->qualityActions as $action)
<h2>{{ $return->movement_number }} · {{ $action->action_label }} · {{ \App\Support\StockQuantity::format($action->quantity) }}</h2><p class="muted">{{ \App\Support\BusinessTime::format($action->created_at) }}</p><p>{{ $action->reason }}</p>
@endforeach
@endforeach
@endif
@endsection
