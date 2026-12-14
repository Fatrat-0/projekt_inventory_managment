@extends('pdf.layout', ['documentTitle'=>$abc?'ABC-elemzés':'Termékstatisztika','scope'=>$scope->label()])
@section('content')
@php
    $money=fn($value)=>$value===null?'Nem állapítható meg':\App\Support\StockValue::format($value).' Ft';
    $quantity=fn($value)=>\App\Support\StockQuantity::format($value);
    $physicalValues=collect($analytics['items'])->keyBy('id');
    $basis=$filters['basis']==='issue'?'Külső kiadások becsült értéke, aktuális egységárakon':'Aktuális fizikai készletérték';
    $category=$filters['category_id']===null?null:$scope->categories->firstWhere('category_id',$filters['category_id']);
    $warehouse=$filters['warehouse_id']===null?null:$scope->warehouses->firstWhere('warehouse_id',$filters['warehouse_id']);
@endphp
<p>Raktár: {{ $warehouse?->warehouse_name ?? ($scope->network()?'Teljes raktárhálózat, összesítve':'Összes jogosult raktár') }} · Kategóriaág: {{ $category?->category_name ?? 'Összes kategória' }} · Termék: {{ $selectedProduct?->product_name ?? 'Összes termék' }}</p>
<p>Forgalmi időszak: {{ $filters['date_from'] }} – {{ $filters['date_to'] }} (Europe/Budapest). A dátum a könyvelt forgalmat és a kiadási ABC-t szűri, az aktuális készletet nem.</p>

@if($scope->network())<p class="muted">Hálózati termékösszesítés; idegen raktári készletsorok és rekeszek nem szerepelnek.</p>@endif
@if($options['show_summary'])
@php
    $metrics=['Nyilvántartott termékek'=>$all->count(),'Pozitív fizikai készletű termékek'=>$all->where('physical','>',0)->count(),'Kifogyott termékek'=>$all->filter(fn($i)=>$i['physical']===0 && $i['available']!==null)->count(),$analytics['globalMinimum']?'Globális minimum alatti termékek':'Helyi minimum alatt érintett termékek'=>$all->where('low',true)->count(),'Ismeretlen elérhetőségű termékek'=>$all->whereNull('available')->count()];
    if($options['show_value'] && $scope->values()) {
        $stockValue=collect($analytics['items'])->contains(fn($item)=>$item['value']===null)?null:collect($analytics['items'])->reduce(fn($sum,$item)=>\App\Support\StockValue::add($sum,$item['value']),'0.00');
        $metrics['Fizikai készletérték, aktuális áron']=$money($stockValue);
    }
@endphp
@include('pdf.summary',['metrics'=>$metrics])
<p class="muted">{{ $analytics['globalMinimum']?'Globális termékminimumok, minden raktár együtt. A készletsor nélküli termék ismert nulla.':'A helyi minimumot sértő, különböző termékeket számoljuk a jogosult raktárkörben.' }}</p>
@endif
@if($options['show_rankings'])
@foreach(($scope->values()?['value'=>'Elemzési érték szerinti Top 10']:[])+['external_out'=>'Könyvelt külső kiadás szerinti Top 10'] as $metric=>$title)
@php($rank=\App\Support\ProductAnalysisPresentation::rank($all,$metric))
<table class="report-table"><thead><tr><th class="section-heading"><h2>{{ $title }}</h2><p>Legfeljebb 10 ismert, pozitív hozzájárulású termék, közös skála. {{ $metric==='value'?$basis:'Darabszám szerinti sorrend; a külső kiadás nem bizonyít értékesítést vagy keresletet.' }} Holtversenyben termékazonosító szerint rendezve.</p></th></tr></thead><tbody>
@forelse($rank as $item)<tr class="bar-row"><td><table class="bar-label"><tr><td>{{ $item['name'] }} · {{ $item['sku'] }}</td><td class="number">{{ $metric==='value'?$money($item[$metric]):$quantity($item[$metric]) }}</td></tr></table><div class="bar"><div class="bar-fill" style="width:{{ \Brick\Math\BigDecimal::of($item[$metric])->multipliedBy(100)->dividedBy($rank->first()[$metric],3,\Brick\Math\RoundingMode::HALF_UP) }}%"></div></div></td></tr>
@empty<tr><td>Nincs pozitív, ismert hozzájárulású termék a hatókörben.</td></tr>@endforelse
</tbody></table>
@endforeach
@endif
@if($options['show_flow'])
@include('pdf.product-flow')
@endif
@if($options['show_abc'] && $scope->values())
<section class="keep"><h2>ABC-elemzés</h2><p>{{ $basis }}: <strong>{{ $money($classification['total']) }}</strong></p>
<p class="muted">Nem árbevétel, nyereség vagy történeti bekerülési érték. A bruttó külső kiadásból a külön kimutatott visszárut nem vonjuk le.</p>
<p>A célküszöb: {{ str_replace('.',',',$filters['a']) }}%; B felső célküszöb: {{ str_replace('.',',',$filters['b']) }}%. A legnagyobb hozzájárulások A, a következők B, a fennmaradó pozitív hozzájárulások C osztályúak. A küszöböt átlépő egész értékcsoport az előző osztályban marad; az azonos értékeket együtt kezeljük. A kerekítés nem változtat a besoroláson.</p>
<table class="report-table"><thead><tr><th>Osztály</th><th>Termékfajták</th><th>Érték</th><th>Arány</th></tr></thead><tbody>
@foreach($classification['groups'] as $key=>$group)<tr><td>{{ ['zero'=>'Nulla értékű','unknown'=>'Nem besorolható'][$key]??$key.' osztály' }}</td><td>{{ $group['count'] }}</td><td>{{ $key==='unknown'?'Nem állapítható meg':$money($group['value']) }}</td><td>{{ $group['share']??'Nem értelmezhető' }}</td></tr>@endforeach
</tbody></table></section>
@if($options['show_abc_chart'])
<section class="chart-block"><h2>Kumulált értékhozzájárulás</h2>
@if($abcChart['points'])<img alt="ABC kumulált diagram" src="{{ \App\Support\ProductPdfPresentation::abc($abcChart) }}" style="width:100%;height:auto"><p class="muted">A szaggatott vonalak a célküszöböket jelzik, nem a tényleges osztályhatárokat. A görbe rajzi pontjai ritkíthatók, a besorolás és a részletes adatok teljesek.</p><p>@foreach($abcChart['bands'] as $band){{ $band['class'] }}: {{ $band['end'] }}. termékig, kumulált {{ $band['label'] }}{{ $loop->last?'':' · ' }}@endforeach</p>
@else<p>Nulla vagy ismeretlen teljes értéknél nincs értelmezhető ABC-görbe. A nulla értékű termék nem C osztályú; ismeretlen teljes összegnél pozitív terméket sem sorolunk be.</p>@endif
</section>
@endif
@if($options['show_abc_details'])@include('pdf.product-details',['detailItems'=>$all,'abcDetails'=>true])@endif
@endif
@if($options['show_details'])<p class="muted">A fő mutatók, rangsorok és ABC a teljes elemzési halmazt követik. A keresés, aktivitás, osztály és listarendezés csak a részletes terméklistát módosítja. Az ABC nem sorol újra a lista szűrése vagy lapozása miatt. A termékszámlálók egy termékfajtát egyszer számolnak, nem készletsorokat vagy darabokat.</p>@include('pdf.product-details',['detailItems'=>$detailRows,'abcDetails'=>false])@endif
@endsection
