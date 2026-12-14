<x-product-layout :context="$filters['context']">
<div class="app-page min-w-0 space-y-4 py-4" data-product-statistics x-data @pageshow.window="if($event.persisted) window.location.reload()">
    <x-page-toolbar title="Termékstatisztika"><x-report-pdf id="product-statistics-pdf" :url="route('reports.product-statistics',request()->except(['page','per_page','lookup','suggest']))" type="product-statistics" title="Termékstatisztika előnézete" label="Statisztika PDF" /></x-page-toolbar><x-operation-feedback />
    @include('products.analysis-filters')
    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach(['Nyilvántartott termékek'=>$all->count(),'Pozitív fizikai készletű termékek'=>$all->where('physical','>',0)->count(),'Kifogyott termékek'=>$all->filter(fn($i)=>$i['physical']===0 && $i['available']!==null)->count(),$analytics['globalMinimum']?'Globális minimum alatti termékek':'Helyi minimum alatt érintett termékek'=>$all->where('low',true)->count(),'Ismeretlen elérhetőségű termékek'=>$all->whereNull('available')->count()] as $label=>$value)
            <div class="min-w-0 rounded-lg border border-gray-200 bg-white p-4"><p class="text-xs text-gray-500">{{ $label }}</p><p data-product-counter="{{ $loop->index }}" @class(['mt-2 text-2xl font-semibold tabular-nums','text-red-700'=>$value>0 && in_array($loop->index,[2,3],true),'text-amber-800'=>$value>0 && $loop->index===4])>{{ $value }}</p></div>
        @endforeach
        @if($scope->values())<div class="rounded-lg border border-gray-200 bg-white p-4"><p class="text-xs">Fizikai készletérték, aktuális áron <x-context-help concept="stock_value" /></p><p class="mt-2 break-words text-xl font-semibold tabular-nums">{{ $classification['total']===null?'Nem állapítható meg':\App\Support\StockValue::format($classification['total']).' Ft' }}</p></div>@endif
    </section>
    <p class="text-xs text-gray-600">{{ $analytics['globalMinimum']?'Globális termékminimumok, minden raktár együtt. A készletsor nélküli termék ismert nulla.':'Csak a kiválasztott jogosult raktárkör készletsorai; a hiányszám helyi minimumot sértő, különböző termékeket számol.' }}</p>
    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
        @foreach(($scope->values()?['value'=>'Készletérték szerinti rangsor']:[])+['external_out'=>'Könyvelt külső kiadás szerinti rangsor'] as $metric=>$title)
        @php
            $rank=\App\Support\ProductAnalysisPresentation::rank($all,$metric);
            $max=$rank->first()[$metric]??'0';
        @endphp
        <section data-product-rank="{{ $metric }}" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4"><h2 class="font-semibold">{{ $title }}</h2>
            <ul class="mt-3 space-y-3">@forelse($rank->take(10) as $item)<li data-rank-product="{{ $item['id'] }}" class="min-w-0"><div class="flex flex-wrap justify-between gap-2 text-sm"><a href="{{ route('products.show',$item['id']) }}" class="min-w-0 break-words text-indigo-700 underline">{{ $item['name'] }} · {{ $item['sku'] }}</a><strong class="tabular-nums">{{ $metric==='value'?\App\Support\StockValue::format($item[$metric]).' Ft':\App\Support\StockQuantity::format($item[$metric]) }}</strong></div><div class="mt-1 h-2 rounded bg-gray-100"><div class="h-full rounded bg-indigo-600" style="width: {{ \Brick\Math\BigDecimal::of($item[$metric])->multipliedBy(100)->dividedBy($max,3,\Brick\Math\RoundingMode::HALF_UP) }}%"></div></div></li>@empty<li class="text-sm text-gray-500">Nincs pozitív, ismert {{ $metric==='value'?'készletértékű':'külső kiadású' }} termék a hatókörben.</li>@endforelse</ul>
            <a href="{{ route('products.statistics',array_replace($filters,['sort_by'=>$metric,'sort_dir'=>'desc','then_by'=>null,'then_dir'=>null,'page'=>null,'search'=>null,'class'=>null,'activity'=>'all'])) }}#product-analysis-list" class="mt-3 inline-block min-h-11 py-3 text-sm text-indigo-700 underline">{{ $metric==='value'?'Teljes készletérték-rangsor':'Teljes mennyiségi rangsor' }}</a>
            <p class="text-xs text-gray-500">Legfeljebb 10 pozitív hozzájárulású termék, közös skála. {{ $metric==='external_out'?'Darabszám szerinti sorrend; eltérhet a becsült kiadási érték szerinti ABC-től. A külső kiadás nem bizonyít értékesítést vagy keresletet.':'Az aktuális készletből számolunk, nem történeti értéket.' }}</p>
        </section>
        @endforeach
    </div>
    @include('products.flow-chart')
    <p class="text-xs text-gray-600">A mozgás nélküli termékek a részletes listában szűrhetők. <x-context-help concept="product_activity" /> Történeti készletszint, készletforgás és fedezeti nap nem számítható hiteles pillanatképek nélkül.</p>
    @include('products.analysis-details')
</div>
</x-product-layout>
