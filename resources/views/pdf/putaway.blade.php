@extends('pdf.layout', ['documentTitle'=>'Betárolási munkalap', 'scope'=>$reference.' · Tétel #'.$item['id']])
@section('content')
<h2>{{ $item['product_name'] }} · {{ $item['sku'] }}</h2><p>Célraktár: {{ $item['warehouse_name'] }}</p>
<table><thead><tr><th>Átvett</th><th>Betárolt</th><th>Betárolásra vár</th></tr></thead><tbody><tr><td>{{ \App\Support\StockQuantity::format($item['received_quantity']) }}</td><td>{{ \App\Support\StockQuantity::format($item['placed_quantity']) }}</td><td>{{ \App\Support\StockQuantity::format($item['pending_putaway_quantity']) }}</td></tr></tbody></table>
<h2>Végrehajtott betárolások</h2><p class="muted">Ezek korábban végrehajtott műveletek, nem a jelenlegi rekeszkészlet kimutatása. A fennmaradó mennyiséghez nincs véglegesített célhely; az ajánlás nem foglalás.</p>
<table><thead><tr><th>Tényleges célrekesz</th><th>Mennyiség</th><th>Időpont</th></tr></thead><tbody>
@forelse($placed as $row)<tr><td>{{ $row->location_code }} · {{ $row->location_name }}</td><td>{{ \App\Support\StockQuantity::format($row->quantity) }}</td><td>{{ \App\Support\BusinessTime::format($row->placed_at) }}</td></tr>
@empty<tr><td colspan="3">Még nincs végrehajtott betárolás.</td></tr>
@endforelse</tbody></table>
@if($options['show_notes'])<h2>Megjegyzés</h2><p>{{ $item['note'] }}</p><div class="scope blank"></div>
@endif
@endsection
