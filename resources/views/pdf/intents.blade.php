@extends('pdf.layout', ['documentTitle'=>'Átmozgatási igénykimutatás'])
@section('content')
<div class="scope">Keresés: {{ $filters['search'] ?? 'nincs' }} · Állapot: {{ \App\Support\TransferIntentDisplay::STATUS[$filters['status'] ?? ''] ?? 'Összes' }} · Prioritás: {{ \App\Support\TransferIntentDisplay::PRIORITY[$filters['priority'] ?? ''] ?? 'Összes' }} · Raktár: {{ $warehouseName }} · Az összes jogosult, szűrt találat szerepel.</div>
<p>Igények száma: {{ $intents->count() }}. Az igény és a készletbiztosítás nem jelent feladást vagy úton lévő készletet.</p>
<table><thead><tr><th style="width:36%">Igény / termék / cikkszám</th><th style="width:25%">Forrás → cél</th><th style="width:10%">Kért mennyiség</th><th style="width:13%">Állapot / prioritás</th><th style="width:16%">Létrehozva / határidő</th></tr></thead><tbody>
@forelse($intents as $intent)
<tr><td><span style="font-size:8px;white-space:nowrap">{{ $intent->reference }}</span><br>{{ $intent->product->product_name }}<br>{{ $intent->product->sku }}</td><td>{{ $intent->fromWarehouse->warehouse_name }} → {{ $intent->toWarehouse->warehouse_name }}</td><td>{{ \App\Support\StockQuantity::format($intent->quantity) }}</td><td>{{ \App\Support\TransferIntentDisplay::STATUS[$intent->status] }}<br>{{ \App\Support\TransferIntentDisplay::PRIORITY[$intent->priority] }}</td><td>{{ \App\Support\BusinessTime::format($intent->created_at) }}<br>{{ \App\Support\TransferIntentDisplay::requestedArrival($intent, true) ?? 'Nincs határidő' }}</td></tr>
@empty
<tr><td colspan="5">Nincs jogosult, szűrésnek megfelelő igény.</td></tr>
@endforelse
</tbody></table>
@if($options['show_notes'])
@foreach($intents->filter(fn($intent)=>filled($intent->note)) as $intent)
<h2>{{ $intent->reference }} · Megjegyzés</h2><p>{{ $intent->note }}</p>
@endforeach
@endif
@endsection
