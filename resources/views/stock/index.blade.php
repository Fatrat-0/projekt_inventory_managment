<x-stock-layout :context="$listContext">
    @php($canManage = in_array(auth()->user()->role, ['admin', 'manager'], true))
    <div class="app-page space-y-4 py-4" x-data="stockListing" :data-stock-view="viewMode" data-standard-list data-listing-page="stock" :data-listing-view="viewMode" @resize.window="updateDefaultView(); closeMenus(true)">
        <x-listing-heading title="Készlet" view-label="Készlet megjelenítése" description="Termékek raktárankénti készlete és helyi minimuma." :rows="$stocks">
            <x-report-pdf id="stock-report-pdf" :url="route('reports.stock', $filters)" type="stock" title="Készletkimutatás előnézete" label="Készletkimutatás PDF" />
            <a href="{{ route('movements.create') }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Új készletmozgás</a>
        </x-listing-heading>
        <x-operation-feedback />
        <section aria-label="Szűrt készletösszesítők" class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-3">
            @foreach(['physical' => ['Fizikai készlet', null, 'db'], 'available' => ['Közvetlenül kiadható', 'positive', 'db'], 'quarantined' => ['Elkülönített készlet', 'quarantined', 'db'], 'low_count' => ['Helyi minimum alatt', 'low', 'készletsor']] as $key => [$label, $status, $unit])
                <a href="{{ route('stock.index', array_replace($filters, ['stock_status' => $status ?? 'all'])) }}" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4 hover:border-indigo-400 focus-visible:ring-2 focus-visible:ring-indigo-500" @if($status !== null && $filters['stock_status'] === $status) aria-current="page" @endif>
                    <p class="text-xs text-gray-500">{{ $label }}</p><p data-stock-summary="{{ $key }}" class="dashboard-text mt-2 text-2xl font-semibold tabular-nums text-gray-900">
                        @if($summary->$key === null)
                            Nem állapítható meg
                        @else
                            {{ number_format($summary->$key, 0, ',', ' ') }} <span class="text-xs font-normal text-gray-500">{{ $unit }}</span>
                        @endif
                    </p>
                </a>
            @endforeach
        </section>
        <p class="text-xs text-gray-500">Az összesítők minden szűrt készletsorra vonatkoznak, nem csak az aktuális oldalra. {{ number_format($summary->products_count, 0, ',', ' ') }} termék · {{ number_format($summary->warehouses_count, 0, ',', ' ') }} raktár.</p>
        @if($summary->unknown_count)
            <a href="{{ route('stock.index', array_replace($filters, ['stock_status' => 'unknown'])) }}" class="inline-block text-sm font-medium text-amber-800 underline">{{ $summary->unknown_count }} készletsor elérhetősége nem számítható. A kiadható összeg új készletellenőrzést igényel.</a>
        @endif
        <form id="stock-filters" method="GET" action="{{ route('stock.index') }}">
            <input type="hidden" name="product_id" value="{{ $filters['product_id'] }}">
            <x-listing-toolbar form="stock-filters" :sorts="\App\Queries\StockListing::SORTS" :$filters :labels="$filterLabels">
                <x-slot:search><x-listing-search :endpoint="route('stock.index')" :query="$filters['search']" id="stock-search" label="Készlet keresése" placeholder="Termék, cikkszám, kategória vagy raktár…" filter-name="product_id" :clear-filter-on-edit="true" results-label="Készleten nyilvántartott termékek" input-class="min-h-11" /></x-slot:search>
                <div class="min-w-0"><label for="stock-warehouse" class="mb-1 block text-xs font-medium text-gray-600">Raktár</label><select id="stock-warehouse" name="warehouse_id" class="w-full min-w-0 rounded-md border-gray-300 text-sm"><option value="">Összes raktár</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->warehouse_id }}" @selected((string)$filters['warehouse_id'] === (string)$warehouse->warehouse_id)>{{ $warehouse->warehouse_name }}</option>@endforeach</select></div>
                    <div class="min-w-0"><label for="stock-category" class="mb-1 block text-xs font-medium text-gray-600">Kategória és alkategóriái</label><select id="stock-category" name="category_id" class="w-full min-w-0 rounded-md border-gray-300 text-sm"><option value="">Összes kategória</option>@foreach($categoryOptions as $category)<option value="{{ $category['id'] }}" @selected((string)$filters['category_id'] === (string)$category['id'])>{{ $category['label'] }}</option>@endforeach</select></div>
                    <div class="min-w-0"><label for="stock-state" class="mb-1 block text-xs font-medium text-gray-600">Készletállapot</label><select id="stock-state" name="stock_status" class="w-full min-w-0 rounded-md border-gray-300 text-sm">@foreach(\App\Queries\StockListing::STATUSES as $value => $label)<option value="{{ $value }}" @selected($filters['stock_status'] === $value)>{{ $label }}</option>@endforeach</select></div>
            </x-listing-toolbar>
        </form>
        <details class="rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-600">
            <summary class="cursor-pointer font-medium">Mit jelentenek a készletértékek?</summary>
            <p class="mt-2">A fizikai készlet a raktárban nyilvántartott teljes darabszám. A közvetlenül kiadható mennyiség a manuális kiadás határa. A teljes kitárolható mennyiség az aktív rekeszekből felhasználható készletet is figyelembe veszi.</p>
            <p class="mt-2">A lista a teljes kitárolható mennyiséget hasonlítja össze a helyi minimummal. A készletrészletek értékei átfedhetnek.</p>
        </details>
        @include('stock.table')
        @include('stock.cards')
        <x-listing-footer :rows="$stocks" form="stock-filters" select-id="stock-per-page" size-label="Készletsorok oldalanként" :sizes="[10, 25, 50, 100]" />
    </div>
</x-stock-layout>
