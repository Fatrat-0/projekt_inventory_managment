@extends('pdf.layout', ['documentTitle' => 'Készletkimutatás'])
@section('content')
<p>Állapotkimutatás; nem megszámlálásra szolgáló leltárív. @if($readAccess?->values() ?? true)A készletérték aktuális egységárakon alapuló nyilvántartási érték.@endif</p>
<div class="scope">{{ implode(' | ', $filterInfo) ?: 'Teljes készletsor-lista, szűrés nélkül.' }} · Az export minden szűrt sort tartalmaz.</div>
<table><thead><tr><th style="width:{{ 26 + ($options['show_category'] ? 0 : 11) + ($options['show_value'] ? 0 : 10) }}%">Termék / cikkszám</th><th style="width:15%">Raktár</th>
@if($options['show_category'])<th style="width:11%">Kategória</th>
@endif<th style="width:7%">Fizikai</th><th style="width:7%">Közvetlenül kiadható</th><th style="width:7%">Kitárolható</th><th style="width:7%">Elkülönített</th><th style="width:10%">Helyi minimum / állapot</th>
@if($options['show_value'])<th style="width:10%">Fizikai érték</th>
@endif</tr></thead><tbody>
@forelse($stocks as $stock)<tr><td>{{ $stock->product->product_name }}<br>{{ $stock->product->sku }}</td><td>{{ $stock->warehouse->warehouse_name }}</td>
@if($options['show_category'])<td>{{ $stock->product->category?->category_name ?? 'Nincs kategória' }}</td>
@endif
@foreach(['quantity','direct_issue_quantity','pickable_quantity','quarantined_quantity'] as $field)<td class="number">{{ \App\Support\StockQuantity::format($stock->$field) }}</td>
@endforeach
<td>{{ \App\Support\StockQuantity::format($stock->min_quantity) }}<br>{{ $stock->pickable_quantity === null ? 'Nem állapítható meg' : ($stock->pickable_quantity < $stock->min_quantity ? 'Minimum alatt' : 'Minimum teljesül') }}
@if($stock->quarantined_quantity > 0)<br>Elkülönített áruval
@endif</td>
@if($options['show_value'])<td class="number">{{ \App\Support\StockValue::format(\App\Support\StockValue::amount($stock->product->price, $stock->quantity)) }} Ft</td>
@endif</tr>
@empty<tr><td colspan="{{ 7 + (int)$options['show_category'] + (int)$options['show_value'] }}">Nincs a szűrésnek megfelelő készletsor.</td></tr>
@endforelse
</tbody></table>
@if($options['show_summary'])
<h2>A teljes szűrt eredmény összesítője · {{ $stocks->count() }} készletsor</h2>
@foreach(['quantity'=>'Fizikai készlet','direct_issue_quantity'=>'Közvetlenül kiadható','pickable_quantity'=>'Kitárolható','quarantined_quantity'=>'Elkülönített'] as $field=>$label)<p>{{ $label }}: <strong>{{ \App\Support\StockQuantity::format($stocks->contains(fn ($stock) => $stock->$field === null) ? null : $stocks->sum($field)) }}</strong></p>
@endforeach
@if($options['show_value'])<p>Fizikai készletérték: <strong>{{ \App\Support\StockValue::format($stocks->reduce(fn ($sum, $stock) => \App\Support\StockValue::add($sum, \App\Support\StockValue::amount($stock->product->price, $stock->quantity)), '0')) }} Ft</strong></p>
@endif
@endif
@endsection
