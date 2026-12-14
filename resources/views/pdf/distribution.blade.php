<table class="report-table"><thead><tr><th class="section-heading">
<h2>Készletmegoszlás · {{ ['physical'=>'Fizikai készlet','available'=>'Kitárolható készlet','direct'=>'Közvetlenül kiadható készlet','stock_value'=>'Fizikai készletérték'][$metric] }}</h2>
<p>{{ $groupName ?? 'Raktárak' }} · A sávok közös skálája a legnagyobb csoportérték. Minden csoport szerepel; folytatáskor ez a fejléc ismétlődik.</p>
@if($hierarchyIssue ?? false)<p class="warning">A hibás kategóriahierarchia miatt a kategóriaeloszlás nem állapítható meg.</p>
@endif
</th></tr></thead><tbody>
@forelse($bars as $bar)
<tr class="bar-row"><td><table class="bar-label"><tr><td>{{ $bar['name'] }}</td><td class="number">{{ $bar['display'][$metric] }}</td></tr></table>
@if(\App\Support\PdfPresentation::distributionContext($bar))<div class="category-path">{{ \App\Support\PdfPresentation::distributionContext($bar) }}</div>
@endif
@if($bar['known'][$metric] && !($hierarchyIssue ?? false))<div class="bar"><div class="bar-fill" style="width:{{ $bar['width'][$metric] }}%"></div></div>
@endif
</td></tr>
@empty
<tr><td>Nincs megjeleníthető csoport.</td></tr>
@endforelse
</tbody></table>
