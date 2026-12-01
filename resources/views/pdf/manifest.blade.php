@extends('pdf.layout', ['documentTitle'=>'Szállítmányjegyzék', 'scope'=>$shipment->shipment_number.' · '.($shipment->dispatch?->snapshot['shipment']['reference'] ?? $shipment->reference)])
@section('content')
@php
    $dispatched = $shipment->dispatch !== null;
    $status = $shipment->status === 'cancelled' ? 'Visszavonva' : (!$dispatched ? 'Tervezet – feladás még nem történt' : ($shipment->transitItems->isEmpty() ? 'Feladott fuvar – átvételi állapot nem állapítható meg' : ($shipment->transitItems->sum('remaining_quantity') === 0 ? 'Teljesítve – minden áru átvéve' : ($shipment->transitItems->sum('received_quantity') > 0 ? 'Részben átvéve' : 'Feladva – úton lévő áru'))));
    $transport = $dispatched ? ($shipment->dispatch->snapshot['cargo'] ?? []) : $cargo;
    $confirmation = $transport['confirmation'] ?? null;
    $recordedCargoVerified = ($confirmation['status'] ?? '') === 'confirmed' && isset($confirmation['gross_weight_grams'], $confirmation['pallet_slots']);
    $vehicle = $dispatched ? ($shipment->dispatch->snapshot['vehicle'] ?? null) : ($cargo['vehicle'] ?? $shipment->vehicle?->capacitySnapshot());
    $date = fn($value) => $value ? \Carbon\Carbon::parse($value)->timezone(config('app.timezone'))->format('Y.m.d H:i') : 'Nincs megadva';
@endphp
<p class="warning"><strong>{{ $status }}</strong><br>Belső munkadokumentum. Nem hivatalos fuvarlevél és nem jogszabály szerinti bizonylat.</p>
<p>Induló raktár: {{ $shipment->dispatch?->snapshot['shipment']['origin_warehouse_name'] ?? $shipment->origin->warehouse_name }}<br>Jármű: {{ $vehicle['name'] ?? 'Nincs megadva' }} {{ $vehicle['registration_number'] ?? '' }}<br>Tervezett indulás: {{ $date($shipment->dispatch?->snapshot['shipment']['planned_departure_at'] ?? $shipment->planned_departure_at) }}<br>Tényleges indulás: {{ $date($shipment->dispatch?->dispatched_at) }}</p>
<p>Jármű teherbírása: {{ isset($vehicle['payload_capacity_grams']) ? \App\Models\WarehouseLocation::formatWeight($vehicle['payload_capacity_grams']).' kg' : 'Nem állapítható meg' }} · Raklapférőhelye: {{ $vehicle['pallet_slots_capacity'] ?? 'Nem állapítható meg' }}</p>
<h2>Rakomány és előkészítés</h2>
<p>Teljes bruttó tömeg: {{ isset($confirmation['gross_weight_grams']) ? \App\Models\WarehouseLocation::formatWeight($confirmation['gross_weight_grams']).' kg' : 'Nem állapítható meg' }} · Raklapigény: {{ $confirmation['pallet_slots'] ?? 'Nem állapítható meg' }}</p>
<p>Rakományadatok állapota: {{ $dispatched ? ($recordedCargoVerified ? 'Feladáskor ellenőrizve' : 'A részletes feladáskori rakományadat nem állapítható meg') : ($recordedCargoVerified ? 'Megerősítve' : 'Új ellenőrzés szükséges') }}</p>
<p>{{ $dispatched ? 'A feladás rögzítve van.' : ('Készletoldali előkészítés: '.($readiness['stock_ready'] ? 'Teljes' : 'Hiányos').' · Fuvaradatok: '.($readiness['transport_ready'] ? 'Ellenőrizve' : 'Ellenőrzés szükséges')) }}</p>
@unless($dispatched)
@foreach($readiness['dispatch_blockers'] ?? [] as $blocker)<p class="warning">{{ $blocker['message'] }}</p>
@endforeach
@endunless
@foreach($plan['stops'] as $stop)
<h2>{{ $stop['position'] }}. megálló · {{ $stop['warehouse_name'] }}</h2>
<table><thead><tr><th>Igény / termék / cikkszám</th><th>{{ $dispatched ? 'Feladott' : 'Tervezett' }}</th>
@if($dispatched)<th>Átvett</th><th>Még átvehető</th>
@endif</tr></thead><tbody>
@foreach($plan['assignments'] as $assignment)
@if($assignment['shipment_stop_id'] === $stop['id'])
@php($intent = $assignment['intent'])
<tr><td>{{ $intent['reference'] }}<br>{{ $intent['product_name'] }} · {{ $intent['sku'] }}</td><td>{{ \App\Support\StockQuantity::format($intent['quantity']) }}</td>
@if($dispatched)
@php($transit = $shipment->transitItems->firstWhere('transfer_intent_id', $intent['id']))<td>{{ \App\Support\StockQuantity::format($transit?->received_quantity) }}</td><td>{{ \App\Support\StockQuantity::format($transit?->remaining_quantity) }}</td>
@endif</tr>
@endif
@endforeach
</tbody></table>
@endforeach
@if($options['show_notes'])<h2>Megjegyzés</h2><p>{{ $shipment->dispatch?->note ?? $shipment->note }}</p>
@endif
@endsection
