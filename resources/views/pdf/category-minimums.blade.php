<div class="table-intro"><h2>{{ $minimumTitle }}</h2><p>Globális kategóriaág-minimumok. Az átfedő szülő- és gyermekágak hiányát nem összegezzük.</p>
@if(!empty($minimumDescription))<p>{{ $minimumDescription }}</p>
@endif
</div>
<table class="report-table"><colgroup><col style="width:40%"><col style="width:16%"><col style="width:12%"><col style="width:13%"><col style="width:19%"></colgroup><thead>

<tr><th style="width:40%">Kategória</th><th style="width:16%" class="number">Kitárolható / minimum</th><th style="width:12%" class="number">Hiány</th><th style="width:13%" class="number">Teljesülés</th><th style="width:19%">Állapot</th></tr></thead><tbody>
@forelse($minimumRows as $row)
<tr><td><strong>{{ $row->category_name }}</strong>
@if(\App\Support\PdfPresentation::parentPath($row->path))<div class="category-path">{{ \App\Support\PdfPresentation::parentPath($row->path) }}</div>
@endif</td>
<td class="number">{{ \App\Support\StockQuantity::format($row->global_metrics['available']) }} / {{ \App\Support\PdfPresentation::minimum($row->aggregate_min_stock) }}</td>
<td class="number">{{ $row->stock_status === 'low' ? \App\Support\StockQuantity::format($row->shortage) : ($row->stock_status === 'unknown' ? 'Nem állapítható meg' : '—') }}</td>
<td class="number">{{ $row->aggregate_min_stock === null ? 'Nincs beállítva' : ($row->global_metrics['available'] === null ? 'Nem állapítható meg' : ($row->aggregate_min_stock === 0 ? 'Nincs pozitív küszöb' : \App\Support\StatisticsPresentation::percentage($row->global_metrics['available'], $row->aggregate_min_stock))) }}</td>
<td>{{ \App\Support\PdfPresentation::state($row) }}
@if(\App\Support\PdfPresentation::descendants($row))<div class="category-path">{{ \App\Support\PdfPresentation::descendants($row) }}</div>
@endif</td></tr>
@empty
<tr><td colspan="5">{{ $minimumEmpty }}</td></tr>
@endforelse
</tbody></table>
