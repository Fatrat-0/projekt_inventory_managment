@extends('pdf.layout', ['documentTitle'=>'Kitárolási munkalap', 'scope'=>$intent->reference.' · Feladat #'.$snapshot['task']['id']])
@section('content')
<h2>{{ $intent->product->product_name }} · {{ $intent->product->sku }}</h2>
<p>{{ $intent->fromWarehouse->warehouse_name }} → {{ $intent->toWarehouse->warehouse_name }}</p>
<p>Prioritás: {{ \App\Support\TransferIntentDisplay::PRIORITY[$intent->priority] ?? $intent->priority }} · Állapot: {{ ['pending'=>'Várakozik','in_progress'=>'Folyamatban','picked'=>'Kitárolva','cancelled'=>'Visszavonva'][$snapshot['task']['status']] }}</p>
<table><thead><tr><th>Kért</th><th>Kitárolt</th><th>Hátralévő kitárolás</th><th>Aktívan összekészítve</th></tr></thead><tbody><tr><td>{{ \App\Support\StockQuantity::format($snapshot['task']['expected_quantity']) }}</td><td>{{ \App\Support\StockQuantity::format($snapshot['task']['staged_quantity']) }}</td><td>{{ \App\Support\StockQuantity::format($snapshot['task']['expected_quantity'] - $snapshot['task']['staged_quantity']) }}</td><td>{{ \App\Support\StockQuantity::format($snapshot['task']['active_staged_quantity']) }}</td></tr></tbody></table>
<h2>Ténylegesen végrehajtott forrásbontás</h2><p class="muted">A javasolt, még nem végrehajtott kitárolást nem tüntetjük fel kijelölt forrásként.</p>
<table><thead><tr><th>Forrástárhely</th><th>Mennyiség</th><th>Végrehajtás</th></tr></thead><tbody>
@forelse($snapshot['allocations'] as $row)<tr><td>{{ $row['location_code'] ?? 'Tárhely nélküli készlet' }}</td><td>{{ \App\Support\StockQuantity::format($row['quantity']) }}</td><td>{{ \Carbon\Carbon::parse($row['performed_at'])->timezone(config('app.timezone'))->format('Y.m.d H:i') }}</td></tr>
@empty<tr><td colspan="3">Még nincs végrehajtott forrásbontás.</td></tr>
@endforelse
</tbody></table>
@if($options['show_notes'])<h2>Megjegyzés</h2><p>{{ $intent->note }}</p><div class="scope blank">Végrehajtási megjegyzés:</div>
@endif
@endsection
