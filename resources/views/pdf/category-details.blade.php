@php($portrait = $options['orientation'] === 'portrait')
@php($financial = $readAccess?->values() ?? true)
@php($globalMinimum = ($scopeMode ?? 'network') === 'network' || ($readAccess?->admin() ?? true))
@php($columns = ($portrait ? 6 : ($options['show_transit'] ? 8 : 7)) - ($financial ? 0 : 1) - ($globalMinimum ? 0 : 2))
<div class="table-intro"><h2>Részletes kategóriaelemzés</h2>
<p>Részletes szűrés: keresés: {{ $filters['search'] ?: 'nincs' }}; kategória: {{ $categories->get($filters['detail_category_id'])?->path ?? 'összes' }}; állapot: {{ ['all'=>'Minden kategória','low'=>'Globális minimum alatt','unknown'=>'Nem állapítható meg','positive'=>'Pozitív fizikai készlet','zero'=>'Nulla fizikai készlet'][$filters['stock_status']] }}. Minden találat szerepel, lapozás nélkül.</p>
<p>Részletes találatok részfáinak uniója: fizikai {{ \App\Support\StockQuantity::format($summary['physical']) }}, kitárolható {{ \App\Support\StockQuantity::format($summary['available']) }}. A szülősorok átfednek a gyermekekkel.</p>
</div>
<table class="report-table category-detail"><colgroup><col style="width:{{ $portrait ? 35 : ($options['show_transit'] ? 34 : 41) }}%"><col style="width:6%">
@if($portrait)<col style="width:18%">@else<col style="width:9%"><col style="width:9%">@endif
@if($financial)<col style="width:{{ $portrait ? 16 : 14 }}%">@endif
@if($globalMinimum)<col style="width:{{ $portrait ? 10 : 9 }}%"><col style="width:{{ $portrait ? 15 : 12 }}%">@endif
@if(!$portrait && $options['show_transit'])<col style="width:7%">@endif
</colgroup><thead>

<tr><th style="width:{{ $portrait ? 35 : ($options['show_transit'] ? 34 : 41) }}%">Kategória / hierarchikus útvonal</th><th class="number" style="width:6%">Fajták</th>
@if($portrait)
<th class="number" style="width:18%">Készlet (db)</th>
@else
<th class="number" style="width:9%">Fizikai</th><th class="number" style="width:9%">Kitárolható</th>
@endif
@if($financial)<th class="number" style="width:{{ $portrait ? 16 : 14 }}%">Fizikai érték</th>@endif
@if($globalMinimum)<th class="number" style="width:{{ $portrait ? 10 : 9 }}%">Globális minimum</th><th style="width:{{ $portrait ? 15 : 12 }}%">Állapot</th>@endif
@if(!$portrait && $options['show_transit'])<th class="number" style="width:7%">Úton lévő</th>
@endif
</tr></thead><tbody>
@forelse(($filters['mode'] === 'tree' ? $outline : $allRows) as $row)
<tr><td style="padding-left:{{ 5 + ($filters['mode'] === 'tree' ? min(4,count($row->ancestors ?? []))*5 : 0) }}px"><strong>{{ $row->category_name }}</strong>
@if(\App\Support\PdfPresentation::parentPath($row->path))<div class="category-path">Szülőág: {{ \App\Support\PdfPresentation::parentPath($row->path) }}</div>
@endif
@if($row->is_context)<div class="category-path">Hierarchikus környezet, nem külön találat</div>
@endif
</td><td class="number">{{ $row->metrics['products_count'] ?? 'Nem állapítható meg' }}</td>
@if($portrait)
<td class="number">
@foreach(['physical'=>'Fizikai','available'=>'Kitárolható'] + ($options['show_transit'] ? ['transit'=>'Úton lévő'] : []) as $field=>$label)<div class="quantity-line"><span class="muted">{{ $label }}:</span> {{ \App\Support\StockQuantity::format($row->metrics[$field]) }}</div>
@endforeach</td>
@else
<td class="number">{{ \App\Support\StockQuantity::format($row->metrics['physical']) }}</td><td class="number">{{ \App\Support\StockQuantity::format($row->metrics['available']) }}</td>
@endif
@if($financial)<td class="number">{{ $row->metrics['stock_value'] === null ? 'Nem állapítható meg' : \App\Support\StockValue::format($row->metrics['stock_value']).' Ft' }}</td>@endif
@if($globalMinimum)<td class="number">{{ \App\Support\PdfPresentation::minimum($row->aggregate_min_stock) }}</td><td class="detail-state">{{ \App\Support\PdfPresentation::state($row) }}
@if(\App\Support\PdfPresentation::descendants($row))<div class="category-path">{{ \App\Support\PdfPresentation::descendants($row) }}</div>
@endif
</td>@endif
@if(!$portrait && $options['show_transit'])<td class="number">{{ \App\Support\StockQuantity::format($row->metrics['transit']) }}</td>
@endif
</tr>
@empty
<tr><td colspan="{{ $columns }}">Nincs részletes találat.</td></tr>
@endforelse
</tbody></table>
