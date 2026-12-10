<section aria-label="Elemzési összesítők" class="grid min-w-0 grid-cols-2 gap-3 xl:grid-cols-4">
    @foreach(['physical' => 'Fizikai készlet', 'available' => 'Kitárolható készlet', 'transit' => $filters['warehouse_id'] ? 'Beérkező úton lévő készlet' : 'Úton lévő készlet'] as $key => $label)
        <div class="min-w-0 rounded-lg border border-gray-200 bg-white p-4"><p class="text-xs text-gray-600">{{ $label }} <x-context-help :concept="$key === 'transit' && $filters['warehouse_id'] ? 'incoming' : $key" :label="$label.' értelmezése'" /></p><p data-category-summary="{{ $key }}" class="mt-2 break-words text-xl font-semibold tabular-nums text-gray-900">{{ \App\Support\StockQuantity::format($analytics['summary'][$key]) }}</p></div>
    @endforeach
    @if(($scopeMode ?? 'network')==='network' || ($readAccess?->admin() ?? true))<div class="min-w-0 rounded-lg border border-gray-200 bg-white p-4"><p class="text-xs text-gray-600">Minimum alatti kategóriák (globális)</p><p data-category-summary="low" class="mt-2 text-xl font-semibold tabular-nums {{ $analytics['low']->isNotEmpty() ? 'text-red-700' : 'text-gray-900' }}">{{ $analytics['low']->count() }}</p></div>@endif
</section>
<p class="text-xs text-gray-600">Az elemzési mutatók a felső két szűrő szerinti kategóriaágat mutatják, kettős számolás nélkül. A tranzit csak a jogosultság szerint megtekinthető tételeket tartalmazza{{ $filters['warehouse_id'] ? ', a kiválasztott célraktár szerint' : ', hálózati szinten egyszer' }}.</p>
@if(($readAccess?->admin() ?? true) && $filters['warehouse_id'])<p role="note" class="rounded-md border border-indigo-100 bg-indigo-50 p-3 text-sm text-indigo-900">A készletadatok a kiválasztott raktárra szólnak. A kategóriaág minimuma és a hiányjelzés továbbra is globális, minden raktár teljes kategóriarészfájára vonatkozik.</p>@endif
<nav aria-label="Elemzett kategória útvonala" class="flex min-w-0 flex-wrap items-center gap-2 text-sm">
    <a href="{{ route('categories.statistics', array_filter(['scope'=>$filters['scope'] ?? 'local', 'warehouse_id' => $filters['warehouse_id'], 'context' => $context])) }}" class="text-indigo-700 underline">Összes kategória</a>
    @foreach($analytics['breadcrumbs'] as $crumb)<span aria-hidden="true" class="text-gray-400">/</span><a href="{{ route('categories.statistics', array_filter(['scope'=>$filters['scope'] ?? 'local', 'category_id' => $crumb['id'], 'warehouse_id' => $filters['warehouse_id'], 'context' => $context])) }}" @if($loop->last) aria-current="page" @endif class="min-w-0 break-words text-indigo-700 underline">{{ $crumb['name'] }}</a>@endforeach
</nav>
@if($analytics['selected'] && (($scopeMode ?? 'network')==='network' || ($readAccess?->admin() ?? true)))<p class="text-sm text-gray-600">{{ $analytics['selected']->category_name }} · Kategóriaág minimuma (globális): {{ $analytics['selected']->aggregate_min_stock === null ? 'Nincs beállítva' : \App\Support\StockQuantity::format($analytics['selected']->aggregate_min_stock) }}@if($analytics['selected']->low_descendant_count) · <span class="font-medium text-red-700">{{ $analytics['selected']->low_descendant_count }} hiányos leszármazott kategória</span>@endif</p>@endif
<div class="grid min-w-0 items-start gap-4 lg:grid-cols-2" data-category-analytics-charts>
    @include('warehouses.statistics-chart', $analytics['composition'] + ['key' => 'stock', 'chartData' => $analytics['composition']])
    <x-stock-distribution :$context :category-bars="$analytics['categoryBars']" :warehouse-bars="$analytics['warehouseBars']" :warehouse-id="$filters['warehouse_id']" :category-id="$filters['category_id']" :issue="$analytics['hierarchyIssue']" :value="$analytics['summary']['stock_value'] ?? null" />
</div>
<p class="text-xs text-gray-600">A szabadon álló mennyiség nem azonos a közvetlenül kiadható készlettel. Az úton lévő készlet nem része a fizikai állománynak.</p>
@if(($scopeMode ?? 'network')==='network' || ($readAccess?->admin() ?? true))
<section aria-labelledby="category-attention" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4" x-data="{ allShortages: false }">
    <header class="flex flex-wrap items-baseline justify-between gap-2"><h2 id="category-attention" class="font-semibold text-gray-900">Figyelmet igénylő kategóriák</h2><span class="text-sm {{ $analytics['low']->isNotEmpty() ? 'text-red-700' : 'text-gray-600' }}">{{ $analytics['low']->count() }} kategória · globális minimumok</span></header>
    @if($analytics['low']->isEmpty())<p class="mt-3 text-sm text-gray-600">Nincs ismert minimum alatti kategória a kiválasztott ágban. Az ismeretlen állapotokat a részletes elemzés külön jelzi.</p>@else
        <ul class="mt-3 max-h-96 space-y-4 overflow-y-auto overscroll-contain">
        @foreach($analytics['low'] as $category)
            <li @if($loop->index >= 5) x-show="allShortages" x-cloak @endif data-category-shortage="{{ $category->getKey() }}">
                <a href="{{ route('categories.statistics', array_filter(['scope'=>$filters['scope'] ?? 'local', 'category_id' => $category->getKey(), 'warehouse_id' => $filters['warehouse_id'], 'context' => $context])) }}" class="break-words text-sm font-semibold text-indigo-700 hover:underline">{{ $category->category_name }}</a><p class="mb-2 break-words text-xs text-gray-500">{{ $category->path }} · #{{ $category->getKey() }}</p>
                @include('categories.minimum-progress')
            </li>
        @endforeach
        </ul>
        @if($analytics['low']->count() > 5)<button type="button" x-cloak @click="allShortages = !allShortages" class="mt-3 min-h-10 text-sm font-medium text-indigo-700" x-text="allShortages ? 'Kevesebb megjelenítése' : 'Összes hiány megjelenítése'">Összes hiány megjelenítése</button>@endif
    @endif
    <details class="mt-3 border-t border-gray-100 pt-3"><summary class="cursor-pointer text-sm font-medium text-indigo-700">Minimumteljesülés minden kategóriánál (globális)</summary><ul class="mt-3 max-h-96 space-y-4 overflow-y-auto">@foreach($analytics['minimumRows'] as $category)<li><p class="mb-1 break-words text-sm font-medium">{{ $category->path }} · #{{ $category->getKey() }}</p>@include('categories.minimum-progress')</li>@endforeach</ul></details>
    <p class="mt-3 text-xs text-gray-500">A szülő saját minimumának teljesülése nem jelenti a leszármazottak megfelelő állapotát. A szülő- és gyermekhiányt nem adjuk össze közös darabszámként.</p>
</section>

@else<p class="text-xs text-gray-600">Ez helyi mennyiségi nézet. A globális kategóriaminimum teljesülése kizárólag a teljes hálózat vezetői összesítésében értékelhető.</p>@endif
