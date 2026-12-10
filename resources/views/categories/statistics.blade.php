<x-category-layout :$context>
    <div class="app-page min-w-0 space-y-4 py-4" data-category-statistics data-standard-list data-listing-page="category-statistics" :data-listing-view="viewMode"
         x-data="categoryStatistics({{ \Illuminate\Support\Js::from(['expanded' => $expandIds, 'branches' => $outline->where('has_children', true)->pluck('category_id')->values()]) }})" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)">
        <x-page-toolbar title="Kategóriastatisztika">
            <x-report-pdf id="category-report-pdf" :url="route('reports.category', $filters)" type="category" title="Kategóriastatisztika előnézete" label="Statisztika PDF"
                :selects="['distribution_metric'=>['when'=>'show_distribution','label'=>'Készletmegoszlás mutatója', 'values'=>['available'=>'Kitárolható készlet','physical'=>'Fizikai készlet','stock_value'=>'Fizikai készletérték']], 'distribution_group'=>['when'=>'show_distribution','label'=>'Készletmegoszlás csoportosítása','values'=>['category'=>'Kategóriák','warehouse'=>'Raktárak']]]" />
        </x-page-toolbar>
        <x-operation-feedback />
        @include('components.read-scope-switch', ['scopeLabel'=>$scopeLabel,'scopeMode'=>$scopeMode])
        @if($issueCount)<p role="alert" class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Hibás, körkörös kategóriakapcsolat található. Az érintett részfák nem összegezhetők megbízhatóan; javítsd a kategóriák szülőkapcsolatát.</p>@endif
        <form id="category-analysis-filters" method="GET" action="{{ route('categories.statistics') }}" class="grid min-w-0 gap-3 rounded-lg border border-gray-200 bg-white p-3 sm:grid-cols-2"
              @category-analysis-selected="const form = $el; const selected = $event.detail.value; $nextTick(() => { if (selected || !form.querySelector('#statistics-category').value.trim()) form.requestSubmit(); })">
            <input type="hidden" name="scope" value="{{ $filters['scope'] ?? 'local' }}">
            @if($context)<input type="hidden" name="context" value="{{ $context }}">@endif
            <div class="min-w-0"><label for="statistics-warehouse" class="mb-1 block text-xs font-medium text-gray-600">Raktár</label><select id="statistics-warehouse" name="warehouse_id" onchange="if(this.name==='warehouse_id' && this.form.elements.namedItem('scope')) this.form.elements.namedItem('scope').value='local'; this.form.requestSubmit()" class="min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm"><option value="">Összes raktár</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->getKey() }}" @selected((string)$filters['warehouse_id'] === (string)$warehouse->getKey())>{{ $warehouse->warehouse_name }}</option>@endforeach</select></div>
            <div class="min-w-0"><label for="statistics-category" class="mb-1 block text-xs font-medium text-gray-600">Kategória</label>
                <x-autocomplete-picker :items="$categoryOptions" id="statistics-category" name="category_id" :value="$filters['category_id']" placeholder="Összes kategória · keresés teljes útvonalra…" event-name="category-analysis-selected" clear-label="Kategóriaszűrő törlése" results-label="Elemzési kategóriaágak" :max-results="12" />
                <noscript><select name="category_id" aria-label="Elemzett kategória JavaScript nélkül" class="mt-2 w-full rounded-md border-gray-300 text-sm"><option value="">Összes kategória</option>@foreach($categoryOptions as $option)<option value="{{ $option['value'] }}" @selected((string)$filters['category_id'] === $option['value'])>{{ $option['label'] }}</option>@endforeach</select></noscript>
            </div>
            <noscript><button type="submit" class="min-h-11 rounded-md bg-indigo-600 px-3 text-sm font-semibold text-white">Elemzés megjelenítése</button></noscript>
            @if($filters['warehouse_id'] || $filters['category_id'])<a href="{{ route('categories.statistics', $context ? ['context' => $context] : []) }}" class="text-xs font-medium text-indigo-700 underline sm:col-span-2">Elemzési szűrők visszaállítása</a>@endif
        </form>
        @include('categories.analytics')
        <section id="category-details" aria-labelledby="category-details-title" class="min-w-0 space-y-3 border-t border-gray-200 pt-4">
        <header class="flex min-w-0 flex-wrap items-center justify-between gap-2"><div class="min-w-0"><h2 id="category-details-title" class="text-lg font-semibold text-gray-900">Részletes kategóriaelemzés</h2><p data-listing-total class="text-xs text-gray-500">{{ $rows->total() }} találat</p></div><div class="flex min-w-0 flex-wrap gap-2"><x-listing-card-columns /><x-listing-view-toggle /></div></header>
        <p class="text-xs text-gray-600">Az alábbi keresés, állapotszűrés és rendezés csak a részletes eredményeket módosítja. A felső elemzés hatóköre változatlan.</p>
        <form id="category-statistics-filters" method="GET" action="{{ route('categories.statistics') }}#category-details" class="space-y-3">
            <input type="hidden" name="mode" value="{{ $filters['mode'] }}"><input type="hidden" name="warehouse_id" value="{{ $filters['warehouse_id'] }}"><input type="hidden" name="category_id" value="{{ $filters['category_id'] }}"><input type="hidden" name="detail_category_id" value="{{ $filters['detail_category_id'] }}">
            <input type="hidden" name="scope" value="{{ $filters['scope'] ?? 'local' }}">
            @if($context)<input type="hidden" name="context" value="{{ $context }}">@endif
            <x-listing-toolbar form="category-statistics-filters" :sorts="\App\Queries\CategoryStatisticsListing::SORTS" :$filters :labels="['search' => $filters['search'], 'detail_category_id' => $categories->get($filters['detail_category_id'])?->path, 'stock_status' => ['low' => 'Globális minimum alatt', 'unknown' => 'Nem számítható', 'positive' => 'Pozitív fizikai készlet', 'zero' => 'Nulla fizikai készlet'][$filters['stock_status']] ?? null]">
                <x-slot:search><x-listing-search :items="$categoryOptions->filter(fn ($option) => in_array((int)$option['value'], $analytics['scopeIds'], true))->values()" :query="$filters['search']" id="category-statistics-search" label="Kategóriastatisztika keresése" placeholder="Keresés a részletes kategóriaelemzésben…" filter-name="detail_category_id" :clear-filter-on-edit="true" /></x-slot:search>
                <div class="min-w-0"><label for="statistics-status" class="mb-1 block text-xs font-medium text-gray-600">Készletállapot</label><select id="statistics-status" name="stock_status" class="min-h-11 w-full rounded-md border-gray-300 text-sm">@foreach(['all' => 'Minden kategória', 'low' => 'Globális minimum alatt', 'unknown' => 'Nem állapítható meg', 'positive' => 'Pozitív fizikai készlet', 'zero' => 'Nulla fizikai készlet'] as $value => $label)@if($value!=='low' || ($scopeMode ?? 'network')==='network' || ($readAccess?->admin() ?? true))<option value="{{ $value }}" @selected($filters['stock_status'] === $value)>{{ $label }}</option>@endif @endforeach</select></div>
            </x-listing-toolbar>
        </form>
        <p class="text-xs text-gray-600" data-detail-summary>Részletes találatok részfáinak uniója: fizikai {{ \App\Support\StockQuantity::format($summary['physical']) }}, kitárolható {{ \App\Support\StockQuantity::format($summary['available']) }}. A szülősor teljes részfát mutat; a környezetként megjelenő őssor nem külön találat.</p>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <nav aria-label="Kategóriastatisztika nézete" class="flex flex-wrap gap-1">@foreach(['tree' => 'Hierarchikus nézet', 'flat' => 'Összes kategória'] as $mode => $label)<a href="{{ route('categories.statistics', array_replace($filters, ['mode' => $mode])) }}#category-details" @if($filters['mode'] === $mode) aria-current="page" @endif class="rounded-md px-3 py-2 text-sm font-medium {{ $filters['mode'] === $mode ? 'bg-indigo-100 text-indigo-800' : 'text-gray-600 hover:bg-gray-100' }}">{{ $label }}</a>@endforeach</nav>
            @if($filters['mode'] === 'tree')<div x-cloak class="flex flex-wrap gap-2"><button type="button" @click="openAll()" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-xs text-gray-700">Összes kibontása</button><button type="button" @click="closeAll()" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-xs text-gray-700">Összes összecsukása</button></div>@endif
        </div>
        @php($displayRows = $filters['mode'] === 'tree' ? $outline : $rows->getCollection())
        @include('categories.statistics-table')
        @include('categories.statistics-cards')
        @if($filters['mode'] === 'flat')
            <x-listing-footer :$rows form="category-statistics-filters" select-id="category-statistics-per-page" />
        @else
            <p class="text-xs text-gray-600">{{ $rows->total() }} találat. A hierarchia teljes, nem lapozott; a kapcsolatok nem szakadnak meg oldalak között. Az Összes kategória nézet lapozható.</p>
        @endif
        </section>
    </div>
</x-category-layout>
