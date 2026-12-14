<x-product-layout :context="$filters['context']">
<div class="app-page min-w-0 space-y-4 py-4" data-product-abc x-data @pageshow.window="if($event.persisted) window.location.reload()">
    <x-page-toolbar title="ABC-elemzés"><x-report-pdf id="product-abc-pdf" :url="route('reports.product-abc',request()->except(['page','per_page','lookup','suggest']))" type="product-abc" title="ABC-elemzés előnézete" label="ABC-elemzés PDF" /></x-page-toolbar><x-operation-feedback />
    @include('products.analysis-filters')
    <section class="rounded-lg border border-gray-200 bg-white p-4"><h2 class="font-semibold">{{ $filters['basis']==='stock'?'Aktuális fizikai készletérték':'Külső kiadások becsült értéke, aktuális egységárakon' }} <x-context-help :concept="$filters['basis']==='stock'?'stock_value':'issue_value'" /></h2><p class="mt-2 break-words text-2xl font-semibold tabular-nums" data-abc-total>{{ $classification['total']===null?'Nem állapítható meg':\App\Support\StockValue::format($classification['total']).' Ft' }}</p><p class="mt-2 text-sm">{{ $all->whereIn('class',['A','B','C'])->count() }} besorolt · <a class="text-indigo-700 underline" href="{{ route('products.abc',array_replace($filters,['class'=>'zero','page'=>null])) }}#product-analysis-list">{{ $all->where('class','zero')->count() }} nulla értékű</a> · <a class="text-indigo-700 underline" href="{{ route('products.abc',array_replace($filters,['class'=>'unknown','page'=>null])) }}#product-analysis-list">{{ $all->where('class','unknown')->count() }} nem besorolható termék</a>.</p><p class="mt-2 text-xs text-gray-600">Nem árbevétel, nyereség vagy történeti bekerülési érték. A bruttó külső kiadásból nem vonjuk le a külön kimutatott visszárut. A besorolás a teljes elemzési hatókörre vonatkozik.</p></section>
    <section aria-label="ABC értékmegoszlás" class="grid min-w-0 gap-3 sm:grid-cols-3">
        @foreach(['A','B','C'] as $class)
        @php
            $group=$classification['groups'][$class];
            $color=['A'=>'#4f46e5','B'=>'#0284c7','C'=>'#0d9488'][$class];
        @endphp
        <a data-abc-summary="{{ $class }}" href="{{ route('products.abc',array_replace($filters,['class'=>$class,'page'=>null])) }}#product-analysis-list" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4 hover:border-indigo-400 focus-visible:ring-2 focus-visible:ring-indigo-600"><h2 class="font-semibold" style="color:{{ $color }}">{{ $class }} osztály</h2><p class="mt-2 text-2xl font-semibold" style="color:{{ $color }}">{{ $group['share'] ?? 'Nem értelmezhető' }}</p><p class="mt-2 text-sm">{{ $group['count'] }} termék</p><p class="mt-1 break-words text-sm tabular-nums">{{ \App\Support\StockValue::format($group['value']) }} Ft</p><span class="mt-2 block text-xs text-indigo-700 underline">Osztály részletei</span></a>
        @endforeach
    </section>
    <p class="text-xs text-gray-600">A küszöböt átlépő termékcsoport még az előző osztályba kerül. Azonos értékeket együtt kezelünk; a tényleges arányok ezért eltérhetnek a {{ $filters['a'] }}% / {{ $filters['b'] }}% célhatároktól. <x-context-help concept="abc_class" /> Az osztályszínek értékhozzájárulást jelölnek, nem készlethiányt vagy veszélyt.</p>
    @include('products.abc-chart')
    @include('products.analysis-details')
</div>
</x-product-layout>
