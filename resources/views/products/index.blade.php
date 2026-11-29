<x-app-layout>
    <div data-standard-list data-listing-page="products" :data-listing-view="viewMode" x-data="productListing" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" @keydown.escape.window="if (!$event.defaultPrevented && !document.querySelector('dialog[open]')) filtersOpen = false">
        <div class="app-page min-w-0 space-y-4 pt-4">
            <x-listing-heading title="Termékek" :rows="$products">
                <a href="{{ route('products.create') }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500">+ Új termék</a>
                        <!-- PDF Gomb és Élő Előnézet Modal -->
                        <div x-data="{
                            open: false,
                            orientation: 'portrait',
                            showFilters: true,
                            showSku: true,
                            showCategory: true,
                            showWarehouses: true,
                            showPrices: false,
                            showCountCol: true,
                            blindMode: false,
                            showSignatures: true,
                            baseUrl: {{ Illuminate\Support\Js::from(route('export.inventory', array_merge(request()->except('page'), ['sort_by' => $sortBy, 'sort_dir' => $sortDir]))) }},
                            get previewUrl() {
                                const url = new URL(this.baseUrl);
                                const setParam = (key, val) => url.searchParams.set(key, val ? '1' : '0');

                                url.searchParams.set('orientation', this.orientation);
                                setParam('show_filters', this.showFilters);
                                setParam('show_sku', this.showSku);
                                setParam('show_category', this.showCategory);
                                setParam('show_warehouses', this.showWarehouses);
                                setParam('show_prices', this.showPrices);
                                setParam('show_count_col', this.showCountCol);
                                setParam('blind_mode', this.blindMode);
                                setParam('show_signatures', this.showSignatures);
                                url.searchParams.set('preview', '1');
                                return url.toString();
                            },
                            get downloadUrl() {
                                const url = new URL(this.previewUrl);
                                url.searchParams.delete('preview');
                                return url.toString();
                            }
                        }" class="inline-block">

                            <button @click="open = true" type="button" class="bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 text-sm font-semibold py-2 px-3.5 rounded-md shadow-sm inline-flex items-center gap-1.5 transition whitespace-nowrap">
                                <x-icon name="document" /> PDF-leltárív
                            </button>

                            <div x-show="open" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto bg-gray-900 bg-opacity-60 flex items-center justify-center p-4">
                                <div @click.away="open = false" class="bg-white rounded-lg shadow-2xl w-full max-w-6xl overflow-hidden flex flex-col md:flex-row" style="height: 88vh;">
                                    <div class="w-full md:w-1/3 bg-gray-50 p-5 border-r border-gray-200 flex flex-col justify-between overflow-y-auto">
                                        <div class="space-y-4">
                                            <div class="flex justify-between items-center border-b pb-2">
                                                <h3 class="text-lg font-bold text-gray-800">PDF Testreszabása</h3>
                                                <button @click="open = false" class="text-gray-400 hover:text-gray-600 font-bold text-xl">&times;</button>
                                            </div>
                                            <div>
                                                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Lap tájolása</p>
                                                <div class="grid grid-cols-2 gap-2">
                                                    <button type="button" @click="orientation = 'portrait'" :class="orientation === 'portrait' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border'" class="py-1.5 px-3 rounded text-sm font-medium transition shadow-sm">▯ Álló (A4)</button>
                                                    <button type="button" @click="orientation = 'landscape'" :class="orientation === 'landscape' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 border'" class="py-1.5 px-3 rounded text-sm font-medium transition shadow-sm">▭ Fekvő (A4)</button>
                                                </div>
                                            </div>
                                            <div>
                                                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Megjelenő oszlopok</p>
                                                <div class="space-y-1.5 bg-white p-3 rounded border border-gray-200">
                                                    <label class="flex items-center space-x-2 text-sm text-gray-700 cursor-pointer"><input type="checkbox" x-model="showSku" class="rounded border-gray-300 text-indigo-600"><span>Cikkszám (SKU)</span></label>
                                                    <label class="flex items-center space-x-2 text-sm text-gray-700 cursor-pointer"><input type="checkbox" x-model="showCategory" class="rounded border-gray-300 text-indigo-600"><span>Kategória</span></label>
                                                    <label class="flex items-center space-x-2 text-sm text-gray-700 cursor-pointer"><input type="checkbox" x-model="showWarehouses" class="rounded border-gray-300 text-indigo-600"><span>Raktári eloszlás részletezése</span></label>
                                                    <label class="flex items-center space-x-2 text-sm text-gray-700 cursor-pointer" :class="blindMode ? 'opacity-50' : ''"><input type="checkbox" x-model="showPrices" :disabled="blindMode" class="rounded border-gray-300 text-indigo-600"><span>Árak és készletérték (Ft)</span></label>
                                                </div>
                                            </div>
                                            <div>
                                                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Leltározási mód</p>
                                                <div class="space-y-2 bg-white p-3 rounded border border-gray-200">
                                                    <label class="flex items-center space-x-2 text-sm text-gray-700 cursor-pointer"><input type="checkbox" x-model="showCountCol" class="rounded border-gray-300 text-indigo-600"><span>„Számolt mennyiség” üres oszlop</span></label>
                                                    <label class="flex items-center space-x-2 text-sm text-amber-800 bg-amber-50 p-1.5 rounded border border-amber-200 cursor-pointer"><input type="checkbox" x-model="blindMode" class="rounded border-amber-400 text-amber-600"><span class="font-semibold">Vakleltár (Mennyiségek elrejtése)</span></label>
                                                </div>
                                            </div>
                                            <div>
                                                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Dokumentum elemek</p>
                                                <div class="space-y-1.5 bg-white p-3 rounded border border-gray-200">
                                                    <label class="flex items-center space-x-2 text-sm text-gray-700 cursor-pointer"><input type="checkbox" x-model="showFilters" class="rounded border-gray-300 text-indigo-600"><span>Aktív szűrők fejlécben</span></label>
                                                    <label class="flex items-center space-x-2 text-sm text-gray-700 cursor-pointer"><input type="checkbox" x-model="showSignatures" class="rounded border-gray-300 text-indigo-600"><span>Aláírási mezők a lap alján</span></label>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="space-y-2 pt-4 border-t mt-4">
                                            <a :href="downloadUrl" @click="open = false" class="w-full bg-green-600 hover:bg-green-700 text-white font-bold py-2.5 px-4 rounded shadow transition flex items-center justify-center gap-2">PDF Letöltése</a>
                                            <button @click="open = false" type="button" class="w-full bg-gray-200 hover:bg-gray-300 text-gray-700 font-semibold py-1.5 px-4 rounded text-sm transition">Bezárás</button>
                                        </div>
                                    </div>
                                    <div class="w-full md:w-2/3 bg-gray-200 p-2 flex flex-col">
                                        <template x-if="open">
                                            <iframe :src="previewUrl" class="w-full h-full rounded border border-gray-300 bg-white shadow-inner"></iframe>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

            </x-listing-heading>
                        @php
                $selectedWarehouse = $warehouses->firstWhere('warehouse_id', $warehouseId);
                $stockLabel = ['low' => 'Minimum alatt', 'out' => 'Nincs kiadható készlet', 'ok' => 'Megfelelő készlet'][$stockStatus] ?? null;
            @endphp
<form id="product-filters" method="GET" action="{{ route('products.index') }}">
            <input type="hidden" name="product_id" value="{{ $filters['product_id'] }}">
            <x-listing-toolbar form="product-filters" :sorts="$sortOptions" :$filters :labels="[
                'search' => $search, 'product_id' => $selectedProduct?->product_name,
                'category_id' => $selectedCategoryObj?->category_name, 'warehouse_id' => $selectedWarehouse?->warehouse_name,
                'stock_status' => $stockLabel,
            ]">
                <x-slot:search><label for="product-search" class="mb-1 block text-xs font-medium text-gray-600">Termékek keresése</label>
                <x-listing-search :endpoint="route('products.index')" :query="$search" id="product-search" label="Termékek keresése"
                        placeholder="Terméknév, cikkszám vagy kategória…" filter-name="product_id" clear-filter-on-edit
                        results-label="Termékjavaslatok" input-help="Minden megadott szónak szerepelnie kell a névben, a cikkszámban vagy a kategóriában." input-class="min-h-11" /></x-slot:search>
                <div>
                                    <label class="block text-xs font-bold text-gray-600 mb-1" for="product-category_id">Kategória</label>
                                    <select id="product-category_id" name="category_id" title="A kiválasztott kategória összes alkategóriájában is keres." aria-describedby="product-category-help" class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                                        <option value="">Összes kategória</option>
                                        @foreach($categoryOptions as $option)
                                            <option value="{{ $option['id'] }}" @selected((string)$categoryId === (string)$option['id'])>
                                                {{ str_repeat('— ', $option['depth']) }}{{ $option['name'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <span id="product-category-help" class="sr-only">A kiválasztott kategória összes alkategóriájában is keres.</span>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-gray-600 mb-1" for="product-warehouse_id">Készleten itt</label>
                                    <select id="product-warehouse_id" name="warehouse_id" class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                                        <option value="">Minden raktár</option>
                                        @foreach($warehouses as $wh)
                                            <option value="{{ $wh->warehouse_id }}" {{ (string)$warehouseId === (string)$wh->warehouse_id ? 'selected' : '' }}>
                                                {{ $wh->warehouse_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-gray-600 mb-1" for="product-stock_status">Összkészlet állapota</label>
                                    <select id="product-stock_status" name="stock_status" class="w-full border-gray-300 rounded-md shadow-sm text-sm">
                                        <option value="">Minden állapot</option>
                                        <option value="low" {{ $stockStatus === 'low' ? 'selected' : '' }}>Minimum alatt</option>
                                        <option value="out" {{ $stockStatus === 'out' ? 'selected' : '' }}>Nincs kiadható (0 db)</option>
                                        <option value="ok" {{ $stockStatus === 'ok' ? 'selected' : '' }}>Megfelelő készlet</option>
                                    </select>
                                </div>
            </x-listing-toolbar>
        </form>
                @if($errors->any())
                    <div role="alert" class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                        Ellenőrizd a megadott szűrőket. <a class="underline" href="{{ route('products.index') }}">Szűrők visszaállítása</a>
                        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif


        </div>
        <!-- TARTALMI RÉSZ -->
        <div class="py-4">
            <div class="app-page ">

                @php
                    $sortUrl = function (string $field) use ($filters, $sortBy, $sortDir) {
                        $next = ['page' => null, 'sort_by' => $field, 'sort_dir' => $sortBy === $field && $sortDir === 'asc' ? 'desc' : 'asc'];
                        if (($filters['then_by'] ?? null) === $field) {
                            $next['then_by'] = $next['then_dir'] = null;
                        }
                        return request()->fullUrlWithQuery($next);
                    };
                    $pageTotalQty = 0;
                    $pageTotalAvailable = 0;
                    $pageTotalQuarantined = 0;
                    $pageTotalValue = 0;
                @endphp


                <!-- A) TÁBLÁZATOS (LISTA) NÉZET -->
                <div data-listing-table class="bg-white shadow-sm sm:rounded-lg border border-gray-200">
                    <div data-listing-scroll class="relative overflow-x-auto sm:rounded-lg">
                        <table class="w-full text-sm text-left text-gray-600">
                            <thead class="text-xs text-gray-700 uppercase bg-gray-100 border-b border-gray-200">
                                <tr>
                                    <th data-listing-column="sku" x-show="columnVisible('sku')" scope="col" aria-sort="{{ $sortBy === 'sku' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5">
                                        <a href="{{ $sortUrl('sku') }}" class="flex items-center gap-1 hover:text-gray-900">
                                            Cikkszám
                                            <span class="{{ $sortBy == 'sku' ? 'text-indigo-700 font-bold' : 'text-gray-400' }}">{{ $sortBy == 'sku' ? ($sortDir == 'asc' ? '↑' : '↓') : '↕' }}</span>
                                        </a>
                                    </th>

                                    <th data-listing-column="product_name" x-show="columnVisible('product_name')" scope="col" aria-sort="{{ $sortBy === 'product_name' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5">
                                        <a href="{{ $sortUrl('product_name') }}" class="flex items-center gap-1 hover:text-gray-900">
                                            Terméknév
                                            <span class="{{ $sortBy == 'product_name' ? 'text-indigo-700 font-bold' : 'text-gray-400' }}">{{ $sortBy == 'product_name' ? ($sortDir == 'asc' ? '↑' : '↓') : '↕' }}</span>
                                        </a>
                                    </th>

                                    <th data-listing-column="category" x-show="columnVisible('category')" scope="col" aria-sort="{{ $sortBy === 'category_name' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5">
                                        <a href="{{ $sortUrl('category_name') }}" class="flex items-center gap-1 hover:text-gray-900">
                                            Kategória
                                            <span class="{{ $sortBy == 'category_name' ? 'text-indigo-700 font-bold' : 'text-gray-400' }}">{{ $sortBy == 'category_name' ? ($sortDir == 'asc' ? '↑' : '↓') : '↕' }}</span>
                                        </a>
                                    </th>

                                    <th data-listing-column="stock" x-show="columnVisible('stock')" scope="col" aria-sort="{{ $sortBy === 'total_stock' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5 relative"
                                        x-data="{ helpOpen: false, helpPinned: false }"
                                        @mouseenter="helpOpen = true" @mouseleave="if (!helpPinned) helpOpen = false"
                                        @focusin="if ($event.target.matches(':focus-visible')) helpOpen = true"
                                        @focusout="if (!$el.contains($event.relatedTarget)) { helpOpen = false; helpPinned = false; }"
                                        @click.outside="helpOpen = false; helpPinned = false"
                                        @keydown.escape.stop="helpOpen = false; helpPinned = false">
                                        <div class="flex items-center gap-1.5">
                                            <a href="{{ $sortUrl('total_stock') }}"
                                                aria-describedby="total-stock-help" class="flex items-center gap-1 hover:text-gray-900">
                                                Összkészlet
                                                <span class="{{ $sortBy == 'total_stock' ? 'text-indigo-700 font-bold' : 'text-gray-400' }}">{{ $sortBy == 'total_stock' ? ($sortDir == 'asc' ? '↑' : '↓') : '↕' }}</span>
                                            </a>
                                            <button type="button" @click.stop="helpPinned = !helpPinned; helpOpen = helpPinned"
                                                :aria-expanded="helpOpen" aria-controls="total-stock-help" aria-label="Az összkészlet értelmezése"
                                                aria-describedby="total-stock-help" class="inline-flex items-center justify-center w-5 h-5 rounded-full border border-gray-300 text-gray-500 normal-case hover:text-indigo-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">i</button>
                                        </div>
                                        <div id="total-stock-help" role="tooltip" x-show="helpOpen" style="display: none;"
                                            class="absolute left-0 top-full z-30 w-64 rounded-lg bg-gray-800 px-3 py-2 text-xs font-normal normal-case leading-relaxed text-white shadow-lg">
                                            A fizikai készlet és a minimum minden raktárra összesítve értendő. A hiányjelzés a kiadható készletet hasonlítja a minimumhoz.
                                        </div>
                                    </th>

                                    <th data-listing-column="price" x-show="columnVisible('price')" scope="col" aria-sort="{{ $sortBy === 'price' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5 text-right">
                                        <a href="{{ $sortUrl('price') }}" class="flex items-center justify-end gap-1 hover:text-gray-900">
                                            Egységár
                                            <span class="{{ $sortBy == 'price' ? 'text-indigo-700 font-bold' : 'text-gray-400' }}">{{ $sortBy == 'price' ? ($sortDir == 'asc' ? '↑' : '↓') : '↕' }}</span>
                                        </a>
                                    </th>

                                    <th data-listing-column="value" x-show="columnVisible('value')" scope="col" aria-sort="{{ $sortBy === 'stock_value' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5 text-right">
                                        <a href="{{ $sortUrl('stock_value') }}" class="inline-flex items-center gap-1 hover:text-gray-900">
                                            Készletérték <span class="{{ $sortBy === 'stock_value' ? 'text-indigo-600' : 'text-gray-400' }}">{{ $sortBy === 'stock_value' ? ($sortDir === 'asc' ? '↑' : '↓') : '↕' }}</span>
                                        </a>
                                    </th>

                                    <x-listing-column-heading actions />
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($products as $product)
                                    @php
                                        $totalStock = (int) ($product->total_stock ?? 0);
                                        $totalAvailable = (int) ($product->total_available ?? 0);
                                        $totalQuarantined = (int) ($product->total_quarantined ?? 0);
                                        $effectiveMin = $product->min_stock_override ?? ($product->category->default_item_min_stock ?? 0);
                                        $isLow = $totalAvailable < $effectiveMin;
                                        $stockWarning = $isLow || $totalAvailable === 0;
                                        $stockValue = $totalStock * $product->price;

                                        $pageTotalQty += $totalStock;
                                        $pageTotalAvailable += $totalAvailable;
                                        $pageTotalQuarantined += $totalQuarantined;
                                        $pageTotalValue += $stockValue;
                                    @endphp
                                    <tr data-product-id="{{ $product->product_id }}" class="bg-white border-b align-top hover:bg-indigo-50/40 transition">
                                        <td data-listing-column="sku" x-show="columnVisible('sku')" class="px-5 py-3.5 font-mono font-normal text-gray-600 whitespace-nowrap">
                                            {{ $product->sku }}
                                        </td>
                                        <td data-listing-column="product_name" x-show="columnVisible('product_name')" class="px-5 py-3.5 font-semibold text-gray-900 [overflow-wrap:anywhere]">
                                            <a class="hover:text-indigo-700 hover:underline" href="{{ route('products.show', ['product' => $product, 'context' => $context]) }}">{{ $product->product_name }}</a>
                                            @if($stockWarning || $totalQuarantined > 0)
                                                <p x-cloak x-show="!columnVisible('stock')" class="mt-1 text-xs font-medium text-amber-800">
                                                    {{ $totalStock === 0 ? 'Kifogyott' : ($totalAvailable === 0 ? 'Nem kiadható' : ($isLow ? 'Minimum alatt' : '')) }}
                                                    @if($totalQuarantined > 0)<span class="block">Elkülönítve {{ $totalQuarantined }} db</span>@endif
                                                </p>
                                            @endif
                                        </td>
                                        <td data-listing-column="category" x-show="columnVisible('category')" class="px-5 py-3.5">
                                            @if($product->category && $product->category->parent)
                                                <span class="text-xs text-gray-400 block">{{ $product->category->parent->category_name }} ➔</span>
                                            @endif
                                            <span class="text-gray-700 font-medium">{{ optional($product->category)->category_name ?? '-' }}</span>
                                        </td>

                                        <!-- KATTINTHATÓ RAKTÁRI KÉSZLETBONTÁS (Odoo Popover) -->
                                        <td data-listing-column="stock" x-show="columnVisible('stock')" class="px-5 py-3.5 whitespace-nowrap relative" x-data="{ stockOpen: false }">
                                            <button type="button" @click="stockOpen = !stockOpen"
                                                class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded border transition shadow-sm {{ $stockWarning ? 'bg-red-100 text-red-800 border-red-300 hover:bg-red-200' : 'bg-green-50 text-green-800 border-green-200 hover:bg-green-100' }}"
                                                title="Kattints a raktárankénti eloszlás megtekintéséhez!">
                                                <span>{{ $totalStock === 0 ? 'Kifogyott ·' : ($totalAvailable === 0 ? 'Nem kiadható ·' : ($isLow ? 'Hiány ·' : '')) }} {{ $totalStock }} db</span>
                                                <span class="font-normal opacity-75">(Min: {{ $effectiveMin }})</span>
                                                <span class="text-[10px] opacity-60">▼</span>
                                            </button>

                                            @if($totalQuarantined > 0)
                                                <p class="mt-1 max-w-xs whitespace-normal text-[11px] font-normal text-gray-500">Kiadható: {{ number_format($totalAvailable, 0, ',', ' ') }} db · <a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $product->product_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ number_format($totalQuarantined, 0, ',', ' ') }} db</a></p>
                                            @endif

                                            <!-- Felugró Raktári Eloszlás Kártya -->
                                            <div x-show="stockOpen" @click.away="stockOpen = false" x-transition style="display: none;"
                                                class="absolute left-5 top-12 z-20 w-64 bg-white rounded-lg shadow-xl border border-gray-200 p-3 text-xs">
                                                <div class="font-bold text-gray-800 border-b pb-1.5 mb-2 flex justify-between items-center">
                                                    <span>Raktári eloszlás</span>
                                                    <span class="text-[11px] font-normal text-gray-500">
                                                        {{ !is_null($product->min_stock_override) ? 'Egyedi min.' : 'Kategória min.' }}
                                                    </span>
                                                </div>
                                                <div class="space-y-1.5">
                                                    @forelse($product->stocks as $st)
                                                        <div>
                                                            <div class="flex justify-between items-center text-gray-700">
                                                                <span class="truncate pr-2">{{ optional($st->warehouse)->warehouse_name ?? '-' }}:</span>
                                                                <span class="font-bold text-gray-900">{{ $st->quantity }} db</span>
                                                            </div>
                                                            @if($st->quarantined_quantity > 0)<p class="mt-1 whitespace-normal text-[11px] text-gray-500">Kiadható: {{ $st->available_quantity }} db · <a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $st->product_id, 'warehouse_id' => $st->warehouse_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ $st->quarantined_quantity }} db</a></p>@endif
                                                        </div>
                                                    @empty
                                                        <div class="text-gray-400 italic">Egyik raktárban sincs készleten.</div>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </td>

                                        <td data-listing-column="price" x-show="columnVisible('price')" class="px-5 py-3.5 whitespace-nowrap text-right font-medium text-gray-700">
                                            {{ number_format($product->price, 0, ',', ' ') }} Ft
                                        </td>

                                        <td data-listing-column="value" x-show="columnVisible('value')" class="px-5 py-3.5 whitespace-nowrap text-right font-semibold text-gray-900">
                                            {{ number_format($stockValue, 0, ',', ' ') }} Ft
                                        </td>

                                        <td data-listing-column="actions" x-show="columnVisible('actions')" class="px-1 py-2">
                                            @include('products.actions', ['variant' => 'table'])
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" :colspan="visibleColumnCount()" role="status" class="px-6 py-10 text-center text-gray-500">
                                            Nincs a szűrési feltételeknek megfelelő termék.
                                            <a href="{{ route('products.index') }}" class="block mt-2 text-indigo-600 font-semibold hover:underline">Összes termék megjelenítése</a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>

                            <!-- ODOO-STÍLUSÚ ÖSSZESÍTŐ LÁBLÉC (TFOOT) -->
                            @if($products->isNotEmpty())
                                <tfoot class="bg-gray-50 border-t-2 border-gray-200 text-xs font-bold text-gray-800">
                                    <tr>
                                        <td data-listing-column="sku" x-show="columnVisible('sku')" class="px-5 py-3"></td>
                                        <td data-listing-column="product_name" x-show="columnVisible('product_name')" class="px-5 py-3"><span class="block">Oldalösszesítő</span>{{ $products->count() }} tétel</td>
                                        <td data-listing-column="category" x-show="columnVisible('category')" class="px-5 py-3"></td>
                                        <td data-listing-column="stock" x-show="columnVisible('stock')" class="px-5 py-3 text-indigo-700">{{ number_format($pageTotalQty, 0, ',', ' ') }} db @if($pageTotalQuarantined > 0)<p class="mt-1 max-w-xs whitespace-normal text-[11px] font-normal text-gray-500">Kiadható: {{ number_format($pageTotalAvailable, 0, ',', ' ') }} db · Elkülönítve: {{ number_format($pageTotalQuarantined, 0, ',', ' ') }} db</p>@endif</td>
                                        <td data-listing-column="price" x-show="columnVisible('price')" class="px-5 py-3"></td>
                                        <td data-listing-column="value" x-show="columnVisible('value')" class="px-5 py-3 text-right text-indigo-700">{{ number_format($pageTotalValue, 0, ',', ' ') }} Ft</td>
                                        <td data-listing-column="actions" x-show="columnVisible('actions')" class="px-1 py-2"></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>

                <!-- B) KANBAN (KÁRTYÁS) NÉZET (Odoo Kanban View) -->
                <div data-listing-cards>
                    @forelse($products as $product)
                        @php
                            $totalStock = (int) ($product->total_stock ?? 0);
                            $totalAvailable = (int) ($product->total_available ?? 0);
                            $totalQuarantined = (int) ($product->total_quarantined ?? 0);
                            $effectiveMin = $product->min_stock_override ?? ($product->category->default_item_min_stock ?? 0);
                            $isLow = $totalAvailable < $effectiveMin;
                            $stockWarning = $isLow || $totalAvailable === 0;
                        @endphp
                        <div data-product-id="{{ $product->product_id }}" class="bg-white rounded-lg shadow-sm border {{ $stockWarning ? 'border-l-4 border-l-red-500 border-gray-200' : 'border-gray-200' }} p-4 flex flex-col justify-between hover:shadow-md transition">
                            <div>
                                <div class="flex flex-wrap justify-between items-start gap-2 mb-2">
                                    <span data-listing-column="sku" x-show="columnVisible('sku')" class="font-mono text-xs font-bold bg-gray-100 text-gray-800 px-2 py-0.5 rounded border">
                                        {{ $product->sku }}
                                    </span>
                                    <span data-listing-column="stock" x-show="columnVisible('stock') || @js($stockWarning)" class="text-xs font-bold px-2 py-0.5 rounded {{ $stockWarning ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                                        {{ $totalStock === 0 ? 'Kifogyott: ' : ($totalAvailable === 0 ? 'Nem kiadható: ' : ($isLow ? 'Minimum alatt: ' : 'Készlet: ')) }}{{ $totalStock }} db (Min: {{ $effectiveMin }})
                                    </span>
                                </div>

                                @if($totalQuarantined > 0)<p class="mb-2 text-xs text-gray-500">Kiadható: {{ number_format($totalAvailable, 0, ',', ' ') }} db · <a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $product->product_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ number_format($totalQuarantined, 0, ',', ' ') }} db</a></p>@endif
                                <div class="mb-1 flex items-start justify-between gap-2">
                                    <h3 class="min-w-0 font-semibold text-gray-900"><a class="hover:text-indigo-700 hover:underline" href="{{ route('products.show', ['product' => $product, 'context' => $context]) }}">{{ $product->product_name }}</a></h3>
                                    @include('products.actions', ['variant' => 'card'])
                                </div>
                                <p data-listing-column="category" x-show="columnVisible('category')" class="text-xs text-gray-500 mb-3 leading-relaxed">
                                    {{ optional(optional($product->category)->parent)->category_name ? $product->category->parent->category_name . ' ➔ ' : '' }}{{ optional($product->category)->category_name }}
                                </p>

                                <!-- Raktári bontás a kártyán -->
                                <details data-listing-column="stock" x-show="columnVisible('stock')" class="bg-gray-50 rounded-md p-2.5 text-xs space-y-2 border border-gray-100 mb-3">
                                    <summary class="cursor-pointer font-medium text-gray-600">Raktári eloszlás · {{ $product->stocks->count() }} raktár</summary>
                                    @forelse($product->stocks as $st)
                                        <div>
                                            <div class="flex justify-between text-gray-700">
                                                <span>{{ optional($st->warehouse)->warehouse_name }}</span>
                                                <span class="font-bold">{{ $st->quantity }} db</span>
                                            </div>
                                            @if($st->quarantined_quantity > 0)<p class="mt-1 whitespace-normal text-[11px] text-gray-500">Kiadható: {{ $st->available_quantity }} db · <a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $st->product_id, 'warehouse_id' => $st->warehouse_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ $st->quarantined_quantity }} db</a></p>@endif
                                        </div>
                                    @empty
                                        <div class="text-gray-400 italic">0 db készleten</div>
                                    @endforelse
                                </details>
                            </div>

                            <div class="flex items-center justify-between pt-3 border-t border-gray-100">
                                <div data-listing-column="price" x-show="columnVisible('price')">
                                    <span class="text-xs text-gray-400 block">Egységár</span>
                                    <span class="font-bold text-gray-900 text-sm">{{ number_format($product->price, 0, ',', ' ') }} Ft</span>
                                </div>
                                <div data-listing-column="value" x-show="columnVisible('value')" class="text-right">
                                    <span class="block text-xs text-gray-500">Készletérték</span>
                                    <span class="text-sm font-bold text-gray-900">{{ number_format($totalStock * $product->price, 0, ',', ' ') }} Ft</span>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div role="status" class="bg-white rounded-lg p-8 text-center text-gray-500 border">
                            Nincs a szűrési feltételeknek megfelelő termék.
                                            <a href="{{ route('products.index') }}" class="block mt-2 text-indigo-600 font-semibold hover:underline">Összes termék megjelenítése</a>
                        </div>
                    @endforelse
                </div>

                <x-listing-footer :rows="$products" form="product-filters" select-id="product-per-page" :sizes="[10, 25, 50, 100]" id="product-list-footer" class="mt-4" />

            </div>
        </div>
    </div>
</x-app-layout>
