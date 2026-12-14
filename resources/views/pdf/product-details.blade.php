<div class="table-intro"><h2>{{ $abcDetails?'Teljes részletes ABC-besorolás':'Részletes terméklista' }}</h2>
@if($abcDetails)<p>A teljes elemzési halmaz, eredeti elemzésiérték-rangsorban; a keresés, aktivitás- és osztályszűrés nem szűkíti. A nulla és nem besorolható termékek is szerepelnek.</p>
@else<p>A teljes szűrt eredmény, minden listalap. Keresés: {{ $filters['search']?:'Nincs' }} · Aktivitás: {{ $filters['activity']==='none'?'Mozgás nélkül':'Minden termék' }}@if($scope->values()) · Osztályszűrő: {{ ['zero'=>'Nulla értékű','unknown'=>'Nem besorolható'][$filters['class']]??($filters['class']?:'Minden osztály') }}@endif.</p><p>Rendezés: @foreach(\App\Support\ListingSort::levels($filters,$sorts,$scope->values()?'value':'name') as $level){{ $sorts[$level['field']] }} {{ $level['direction']==='desc'?'csökkenő':'növekvő' }}{{ $loop->last?'':' / ' }}@endforeach; holtversenyben termékazonosító. Az ABC-ranghoz tartozó arányokat ez nem számítja újra.</p>@endif
</div>
@if($detailItems->isEmpty())<p>Nincs a kiválasztott szűrésnek megfelelő termék.</p>
@else
<table class="report-table"><thead><tr><th style="width:30%">Termék / cikkszám / kategória</th><th>{{ $abcDetails?($filters['basis']==='issue'?'Időszaki külső kiadás':'Fizikai készlet'):'Fizikai készlet' }}</th>
@if(!$abcDetails)<th>Kitárolható</th><th>Külső bevétel / kiadás</th>@endif
@if($scope->values())<th>{{ $abcDetails?'Elemzési érték':'Fizikai készletérték' }}</th>@endif
@if($abcDetails)<th>Osztály</th><th>Egyedi / kumulált arány</th>@endif
</tr></thead><tbody>
@foreach($detailItems as $item)<tr><td>{{ $item['name'] }}<div class="muted">{{ $item['sku'] }} · {{ $item['category'] }}</div></td><td class="number">{{ $quantity($abcDetails?$item['quantity']:$item['physical']) }}</td>
@if(!$abcDetails)<td class="number">{{ $quantity($item['available']) }}</td><td class="number">{{ $quantity($item['external_in']) }} / {{ $quantity($item['external_out']) }}</td>@endif
@if($scope->values())<td class="number">{{ $money($abcDetails?$item['value']:$physicalValues[$item['id']]['value']) }}</td>@endif
@if($abcDetails)<td>{{ ['zero'=>'Nulla értékű','unknown'=>'Nem besorolható'][$item['class']]??$item['class'] }}</td><td>{{ $item['share']??'Nem értelmezhető' }} / {{ $item['cumulative']??'Nem értelmezhető' }}</td>@endif
</tr>@endforeach
</tbody></table>
@endif
