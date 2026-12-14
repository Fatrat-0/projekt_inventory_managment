@extends('pdf.layout', ['documentTitle'=>'Utánpótlási javaslatok', 'scope'=>'Célraktár: '.$stock->warehouse->warehouse_name])
@section('content')
<p class="scope">{{ $stock->product->product_name }} · {{ $stock->product->sku }}</p>
<p class="warning">A dokumentum döntés-előkészítő kimutatás. Nem hoz létre átmozgatási igényt, nem foglal készletet, és nem garantálja a javasolt mennyiségek későbbi rendelkezésre állását.</p>
<p class="muted">Időzóna: Europe/Budapest. Egy célraktári készletsor, a képernyős áttekintéssel azonos szabályok és jogosult forrásraktárak; nem kombinált készletelosztási terv.</p>
@if($options['show_summary'])
@include('pdf.summary',['metrics'=>['Jelenlegi hiány'=>\App\Support\StockQuantity::format($currentShortage),'Kitárolható készlet'=>\App\Support\StockQuantity::format($balance->pickable_quantity===null?null:(int)$balance->pickable_quantity),'Helyi minimum'=>\App\Support\StockQuantity::format((int)$balance->min_quantity),'Ténylegesen úton lévő utánpótlás'=>\App\Support\StockQuantity::format((int)$incoming),'Még fel nem adott aktív igények'=>\App\Support\StockQuantity::format((int)$planned),'Úton lévőn felül még szükséges'=>\App\Support\StockQuantity::format($balance->pickable_quantity===null?null:($proposal?(int)$proposal->shortage:0))]])
@endif
@if($balance->pickable_quantity===null)<p class="warning">Az elérhetőség és a javasolható mennyiség nem állapítható meg. Először a készleteltérést kell rendezni.</p>
@elseif(!$proposal)<p>Nincs további javasolt mennyiség a meglévő szabály szerint. Az úton lévő áru még nem helyi készlet, beérkezése nem garantált.</p>@endif
@if($planned>0)<p class="warning">Már van feladás előtti igény. Új igény helyett először a meglévő folyamatot ellenőrizd. Az alábbi alternatívák nem új igényindítási utasítások.</p>@endif
@if($options['show_sources'])
<h2>Forrásraktári lehetőségek</h2><p>A szabály: közvetlenül kiadható mennyiség, legfeljebb a forrás helyi minimum feletti kitárolható többlete. Minden sor külön alternatíva; a javasolt mennyiségek és fennmaradó hiányok nem összegezhetők.</p>
@if($donors->isEmpty())<p>Nincs megfelelő, jogosultság szerint elérhető forrásraktár. A védett készletet nem ajánljuk fel.</p>
@else
<table class="report-table"><thead><tr><th>Forrásraktár</th><th>Átmozgatható többlet</th><th>Javasolt mennyiség</th><th>Ezután fennmaradó hiány</th>@if($options['show_notes'])<th>Megjegyzés</th>@endif</tr></thead><tbody>
@forelse($donors as $donor)<tr><td>{{ $donor->warehouse_name }}</td><td>{{ \App\Support\StockQuantity::format((int)$donor->surplus) }}</td><td>{{ \App\Support\StockQuantity::format($donor->suggested_quantity) }}</td><td>{{ \App\Support\StockQuantity::format($donor->remaining_shortage) }}</td>@if($options['show_notes'])<td class="blank"></td>@endif</tr>@empty<tr><td colspan="{{ 4+(int)$options['show_notes'] }}">Nincs megfelelő, jogosultság szerint elérhető forrásraktár. A védett készletet nem ajánljuk fel.</td></tr>@endforelse
</tbody></table>
@endif
@endif
@if($options['show_ongoing'])
<h2>Megtekinthető folyamatban lévő igények</h2>
@if($intents->isEmpty())<p>Nincs megtekinthető aktív igény.</p>
@else
<table class="report-table"><thead><tr><th>Igény</th><th>Kért mennyiség</th><th>Állapot</th></tr></thead><tbody>
@forelse($intents as $intent)<tr><td>{{ $intent->reference }}</td><td>{{ \App\Support\StockQuantity::format((int)$intent->quantity) }}</td><td>{{ \App\Support\TransferIntentDisplay::STATUS[$intent->status] }} · {{ $intent->transitItem?'Feladva':'Még nincs feladva' }}</td></tr>@empty<tr><td colspan="3">Nincs megtekinthető aktív igény.</td></tr>@endforelse
</tbody></table>
@endif
<p class="muted">A foglalás és az összekészítés ugyanannak az igénynek az állapota, nem újabb hozzáadandó utánpótlás.</p>
@endif
@endsection
