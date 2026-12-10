<x-product-layout :context="$context ?? ''">
    <div data-standard-list data-listing-page="products" :data-listing-view="viewMode" x-data="productListing" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" @keydown.escape.window="if (!$event.defaultPrevented && !document.querySelector('dialog[open]')) filtersOpen = false">
        <div class="app-page min-w-0 space-y-4 pt-4">
            <x-listing-heading title="Termékek" :rows="$products">
                @can('manage-master-data')<a href="{{ route('products.create') }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500">+ Új termék</a>@endcan
                @php
                    $inventoryWarehouse = $warehouses->firstWhere('warehouse_id', $warehouseId);
                @endphp
                @if($readAccess?->hasLocal() ?? true)<x-pdf-preview id="product-inventory-pdf" :url="route('export.inventory', array_merge(request()->except('page'), ['sort_by'=>$sortBy,'sort_dir'=>$sortDir]))"
                    title="Leltárív PDF-előnézete" button-label="PDF-leltárív"
                    :options="['orientation'=>'portrait','document_title'=>'','show_filters'=>true,'show_sku'=>true,'show_category'=>true,'show_warehouses'=>true,'show_prices'=>false,'show_count_col'=>true,'blind_mode'=>false,'show_signatures'=>true]"
                    :checkboxes="['show_sku'=>'Cikkszám (SKU)','show_category'=>'Kategória','show_warehouses'=>'Raktári eloszlás részletezése','show_prices'=>'Árak és készletérték (Ft)','show_count_col'=>'„Számolt mennyiség” üres oszlop','blind_mode'=>'Vakleltár (Mennyiségek elrejtése)','show_filters'=>'Aktív szűrők fejlécben','show_signatures'=>'Aláírási mezők a lap alján']"
                    :force-when="['show_count_col'=>'blind_mode']" :disabled-when="['show_prices'=>'blind_mode']"
                    description="A leltárív a szűrt termékek jogosult raktárkörben látható fizikai készletét tartalmazza. A raktárszűrő csak a termékek körét szűkíti. Vakleltárban a mennyiségek és az értékek nem jelennek meg.">
                    <p class="text-xs font-semibold text-gray-800">Leltár hatóköre: jogosult raktárak.</p>
                    @if($inventoryWarehouse)
                        <p class="text-xs text-gray-600">A termékkör raktárszűrője: {{ $inventoryWarehouse->warehouse_name }}.</p>
                        @if(in_array(auth()->user()->role, ['admin','manager'], true))
                            <a href="{{ route('warehouses.inventory-preview', $inventoryWarehouse) }}" class="block text-xs font-medium text-indigo-700 underline">Csak ennek a raktárnak a leltáríve</a>
                            <p class="text-xs text-gray-600">A külön nézet a raktár teljes helyi készletsorlistájából indul, saját szűrésekkel.</p>
                        @endif
                    @endif
                </x-pdf-preview>@endif
            </x-listing-heading>
            @cannot('manage-master-data')
                <p class="text-xs text-gray-600">Hiányzó termék, csomagolás vagy partner létrehozásához és módosításához raktárvezetői jogosultság szükséges.</p>
            @endcannot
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

@if($readAccess?->hasLocal() ?? true)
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
@endif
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

                                    @if($readAccess?->hasLocal() ?? true)
<th data-listing-column="stock" x-show="columnVisible('stock')" scope="col" aria-label="Összkészlet" aria-sort="{{ $sortBy === 'total_stock' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5">
                                        <div class="flex items-center gap-1.5"><a href="{{ $sortUrl('total_stock') }}" class="flex items-center gap-1 hover:text-gray-900">Összkészlet <span class="{{ $sortBy == 'total_stock' ? 'text-indigo-700 font-bold' : 'text-gray-400' }}">{{ $sortBy == 'total_stock' ? ($sortDir == 'asc' ? '↑' : '↓') : '↕' }}</span></a><x-context-help concept="product_stock" label="Az összkészlet értelmezése" id="total-stock-help" /></div>
                                    </th>
@endif


                                    @if($readAccess?->values() ?? true)
<th data-listing-column="price" x-show="columnVisible('price')" scope="col" aria-sort="{{ $sortBy === 'price' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5 text-right">
                                        <a href="{{ $sortUrl('price') }}" class="flex items-center justify-end gap-1 hover:text-gray-900">
                                            Egységár
                                            <span class="{{ $sortBy == 'price' ? 'text-indigo-700 font-bold' : 'text-gray-400' }}">{{ $sortBy == 'price' ? ($sortDir == 'asc' ? '↑' : '↓') : '↕' }}</span>
                                        </a>
                                    </th>
@endif


                                    @if($readAccess?->values() ?? true)
<th data-listing-column="value" x-show="columnVisible('value')" scope="col" aria-sort="{{ $sortBy === 'stock_value' ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}" class="px-5 py-3.5 text-right">
                                        <a href="{{ $sortUrl('stock_value') }}" class="inline-flex items-center gap-1 hover:text-gray-900">
                                            Készletérték <span class="{{ $sortBy === 'stock_value' ? 'text-indigo-600' : 'text-gray-400' }}">{{ $sortBy === 'stock_value' ? ($sortDir === 'asc' ? '↑' : '↓') : '↕' }}</span>
                                        </a>
                                    </th>
@endif


                                    <x-listing-column-heading actions />
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($products as $product)
                                    @php
                                        $totalStock = (int) ($product->total_stock ?? 0);
                                        $totalAvailable = $product->total_available === null ? null : (int) $product->total_available;
                                        $totalQuarantined = (int) ($product->total_quarantined ?? 0);
                                        $effectiveMin = $product->minimum_quantity;
                                        $isLow = $product->stock_state === 'low';
                                        $stockWarning = $product->stock_state !== 'ok';
                                        $stockValue = ($readAccess?->values() ?? true) ? $product->physical_stock_value : null;

                                        $pageTotalQty += $totalStock;
                                        $pageTotalAvailable = $pageTotalAvailable === null || $totalAvailable === null ? null : $pageTotalAvailable + $totalAvailable;
                                        $pageTotalQuarantined += $totalQuarantined;
                                        if ($stockValue !== null) $pageTotalValue = \App\Support\StockValue::add($pageTotalValue, $stockValue);
                                    @endphp
                                    <tr data-product-id="{{ $product->product_id }}" class="bg-white border-b align-top hover:bg-indigo-50/40 transition">
                                        <td data-listing-column="sku" x-show="columnVisible('sku')" class="px-5 py-3.5 font-mono font-normal text-gray-600 whitespace-nowrap">
                                            {{ $product->sku }}
                                        </td>
                                        <td data-listing-column="product_name" x-show="columnVisible('product_name')" class="px-5 py-3.5 font-semibold text-gray-900 [overflow-wrap:anywhere]">
                                            <a class="hover:text-indigo-700 hover:underline" href="{{ route('products.show', ['product' => $product, 'context' => $context]) }}">{{ $product->product_name }}</a>
                                            @if($stockWarning || $totalQuarantined > 0)
                                                <p x-cloak x-show="!columnVisible('stock')" class="mt-1 text-xs font-medium text-amber-800">
                                                    {{ $product->stock_state_label }}
                                                    @if($totalQuarantined > 0 || $totalAvailable !== $totalStock)<span class="block">Elkülönítve {{ $totalQuarantined }} db</span>@endif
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
                                        @if($readAccess?->hasLocal() ?? true)
<td data-listing-column="stock" x-show="columnVisible('stock')" class="px-5 py-3.5 whitespace-nowrap relative" x-data="{ stockOpen: false }">
                                            <button type="button" @click="stockOpen = !stockOpen"
                                                class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded border transition shadow-sm {{ $stockWarning ? 'bg-red-100 text-red-800 border-red-300 hover:bg-red-200' : 'bg-green-50 text-green-800 border-green-200 hover:bg-green-100' }}"
                                                title="Kattints a raktárankénti eloszlás megtekintéséhez!">
                                                <span>{{ $product->stock_state === 'ok' ? '' : $product->stock_state_label.' ·' }} {{ $totalStock }} db</span>
                                                <span class="font-normal opacity-75">(Min: {{ $effectiveMin ?? 'nincs beállítva' }})</span>
                                                <span class="text-[10px] opacity-60">▼</span>
                                            </button>

                                            @if($totalQuarantined > 0 || $totalAvailable !== $totalStock)
                                                <p class="mt-1 max-w-xs whitespace-normal text-[11px] font-normal text-gray-500">Kiadható: {{ \App\Support\StockQuantity::format($totalAvailable) }} · <a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $product->product_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ number_format($totalQuarantined, 0, ',', ' ') }} db</a></p>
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
                                                            @if($st->quarantined_quantity > 0 || $st->pickable_quantity === null || (int) $st->pickable_quantity !== (int) $st->quantity)<p class="mt-1 whitespace-normal text-[11px] text-gray-500">Kiadható: {{ \App\Support\StockQuantity::format($st->pickable_quantity) }} · <a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $st->product_id, 'warehouse_id' => $st->warehouse_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ $st->quarantined_quantity }} db</a></p>@endif
                                                        </div>
                                                    @empty
                                                        <div class="text-gray-400 italic">Egyik raktárban sincs készleten.</div>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </td>
@endif


                                        @if($readAccess?->values() ?? true)
<td data-listing-column="price" x-show="columnVisible('price')" class="px-5 py-3.5 whitespace-nowrap text-right font-medium text-gray-700">
                                            {{ \App\Support\StockValue::format($product->price) }} Ft
                                        </td>
@endif


                                        @if($readAccess?->values() ?? true)
<td data-listing-column="value" x-show="columnVisible('value')" class="px-5 py-3.5 whitespace-nowrap text-right font-semibold text-gray-900">
                                            {{ \App\Support\StockValue::format($stockValue) }} Ft
                                        </td>
@endif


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
                                        @if($readAccess?->hasLocal() ?? true)
<td data-listing-column="stock" x-show="columnVisible('stock')" class="px-5 py-3 text-indigo-700">{{ number_format($pageTotalQty, 0, ',', ' ') }} db @if($pageTotalQuarantined > 0)<p class="mt-1 max-w-xs whitespace-normal text-[11px] font-normal text-gray-500">Kiadható: {{ \App\Support\StockQuantity::format($pageTotalAvailable) }} · Elkülönítve: {{ number_format($pageTotalQuarantined, 0, ',', ' ') }} db</p>@endif</td>
@endif

                                        @if($readAccess?->values() ?? true)
<td data-listing-column="price" x-show="columnVisible('price')" class="px-5 py-3"></td>
@endif

                                        @if($readAccess?->values() ?? true)
<td data-listing-column="value" x-show="columnVisible('value')" class="px-5 py-3 text-right text-indigo-700">{{ \App\Support\StockValue::format($pageTotalValue) }} Ft</td>
@endif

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
                            $totalAvailable = $product->total_available === null ? null : (int) $product->total_available;
                            $totalQuarantined = (int) ($product->total_quarantined ?? 0);
                            $effectiveMin = $product->minimum_quantity;
                            $isLow = $product->stock_state === 'low';
                            $stockWarning = $product->stock_state !== 'ok';
                        @endphp
                        <div data-product-id="{{ $product->product_id }}" class="bg-white rounded-lg shadow-sm border {{ $stockWarning ? 'border-l-4 border-l-red-500 border-gray-200' : 'border-gray-200' }} p-4 flex flex-col justify-between hover:shadow-md transition">
                            <div>
                                <div class="flex flex-wrap justify-between items-start gap-2 mb-2">
                                    <span data-listing-column="sku" x-show="columnVisible('sku')" class="font-mono text-xs font-bold bg-gray-100 text-gray-800 px-2 py-0.5 rounded border">
                                        {{ $product->sku }}
                                    </span>
                                    @if($readAccess?->hasLocal() ?? true)
<span data-listing-column="stock" x-show="columnVisible('stock') || @js($stockWarning)" class="text-xs font-bold px-2 py-0.5 rounded {{ $stockWarning ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                                        {{ $product->stock_state_label }}: {{ $totalStock }} db (Min: {{ $effectiveMin ?? 'nincs beállítva' }})
                                    </span>
@endif

                                </div>

                                @if($totalQuarantined > 0 || $totalAvailable !== $totalStock)<p class="mb-2 text-xs text-gray-500">Kiadható: {{ \App\Support\StockQuantity::format($totalAvailable) }} · <a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $product->product_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ number_format($totalQuarantined, 0, ',', ' ') }} db</a></p>@endif
                                <div class="mb-1 flex items-start justify-between gap-2">
                                    <h3 class="min-w-0 font-semibold text-gray-900"><a class="hover:text-indigo-700 hover:underline" href="{{ route('products.show', ['product' => $product, 'context' => $context]) }}">{{ $product->product_name }}</a></h3>
                                    @include('products.actions', ['variant' => 'card'])
                                </div>
                                <p data-listing-column="category" x-show="columnVisible('category')" class="text-xs text-gray-500 mb-3 leading-relaxed">
                                    {{ optional(optional($product->category)->parent)->category_name ? $product->category->parent->category_name . ' ➔ ' : '' }}{{ optional($product->category)->category_name }}
                                </p>

                                <!-- Raktári bontás a kártyán -->
                                @if($readAccess?->hasLocal() ?? true)
<details data-listing-column="stock" x-show="columnVisible('stock')" class="bg-gray-50 rounded-md p-2.5 text-xs space-y-2 border border-gray-100 mb-3">
                                    <summary class="cursor-pointer font-medium text-gray-600">Raktári eloszlás · {{ $product->stocks->count() }} raktár</summary>
                                    @forelse($product->stocks as $st)
                                        <div>
                                            <div class="flex justify-between text-gray-700">
                                                <span>{{ optional($st->warehouse)->warehouse_name }}</span>
                                                <span class="font-bold">{{ $st->quantity }} db</span>
                                            </div>
                                            @if($st->quarantined_quantity > 0 || $st->pickable_quantity === null || (int) $st->pickable_quantity !== (int) $st->quantity)<p class="mt-1 whitespace-normal text-[11px] text-gray-500">Kiadható: {{ \App\Support\StockQuantity::format($st->pickable_quantity) }} · <a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $st->product_id, 'warehouse_id' => $st->warehouse_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ $st->quarantined_quantity }} db</a></p>@endif
                                        </div>
                                    @empty
                                        <div class="text-gray-400 italic">Nincs készletsor a jogosult raktárkörben</div>
                                    @endforelse
                                </details>
@endif

                            </div>

                            <div class="flex items-center justify-between pt-3 border-t border-gray-100">
                                @if($readAccess?->values() ?? true)
<div data-listing-column="price" x-show="columnVisible('price')">
                                    <span class="text-xs text-gray-400 block">Egységár</span>
                                    <span class="font-bold text-gray-900 text-sm">{{ \App\Support\StockValue::format($product->price) }} Ft</span>
                                </div>
@endif

                                @if($readAccess?->values() ?? true)
<div data-listing-column="value" x-show="columnVisible('value')" class="text-right">
                                    <span class="block text-xs text-gray-500">Készletérték</span>
                                    <span class="text-sm font-bold text-gray-900">{{ \App\Support\StockValue::format($product->physical_stock_value) }} Ft</span>
                                </div>
@endif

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
</x-product-layout>
