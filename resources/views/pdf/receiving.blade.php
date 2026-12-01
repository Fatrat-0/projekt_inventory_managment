@extends('pdf.layout', ['documentTitle'=>'Átvételi munkalap', 'scope'=>$snapshot['shipment']['shipment_number'].' · '.$snapshot['stop']['position'].'. megálló'])
@section('content')
<p>{{ $snapshot['shipment']['origin_warehouse_name'] }} → {{ $snapshot['stop']['warehouse_name'] }}</p>
<p>Állapot: {{ ['pending'=>'Átvételre vár','partial'=>'Részben átvéve','received'=>'Teljesen átvéve'][$snapshot['stop']['receiving_status']] }} · Feladva: {{ \Carbon\Carbon::parse($snapshot['dispatch']['dispatched_at'])->timezone(config('app.timezone'))->format('Y.m.d H:i') }}</p>
<table><thead><tr><th style="width:40%">Igény / termék / cikkszám</th><th style="width:15%">Feladott</th><th style="width:15%">Átvett</th><th style="width:15%">Még átvehető</th><th style="width:15%">Ténylegesen átvett (db)</th></tr></thead><tbody>
@forelse($snapshot['items'] as $row)<tr><td><span style="font-size:8px;white-space:nowrap">{{ $row['intent_reference'] }}</span><br>{{ $row['product_name'] }}<br>{{ $row['sku'] }}</td><td>{{ \App\Support\StockQuantity::format($row['dispatched_quantity']) }}</td><td>{{ \App\Support\StockQuantity::format($row['received_quantity']) }}</td><td>{{ \App\Support\StockQuantity::format($row['remaining_quantity']) }}</td><td class="blank"></td></tr>
@empty<tr><td colspan="5">Nincs átvételi tétel.</td></tr>
@endforelse
</tbody></table>
@if($options['show_notes'])<h2>Eltérés, sérülés és megjegyzés</h2><div class="scope blank"></div>
@endif
@endsection
