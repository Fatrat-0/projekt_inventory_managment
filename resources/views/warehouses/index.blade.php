<x-warehouse-layout :$context>
    <div class="app-page space-y-4 py-4" data-standard-list data-listing-page="warehouses" x-data="listingView('warehouses')" :data-listing-view="viewMode" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)">
        <x-listing-heading title="Raktárak" :rows="$warehouses">
            @can('manage-master-data')<a href="{{ route('warehouses.create', ['context' => $context]) }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500">+ Új raktár</a>@endcan
        </x-listing-heading>
        <x-operation-feedback />
        <form id="warehouse-filters" method="GET" action="{{ route('warehouses.index') }}">
            <input type="hidden" name="warehouse_id" value="{{ $filters['warehouse_id'] }}">
            <x-listing-toolbar form="warehouse-filters" :sorts="\App\Queries\WarehouseListing::SORTS" :$filters :labels="['search' => $filters['search'], 'warehouse_id' => $selectedWarehouse ? ['label' => $selectedWarehouse->warehouse_name, 'remove' => 'Kiválasztott raktár szűrésének törlése'] : null, 'stock' => ['stocked' => 'Van készleten termék', 'empty' => 'Nincs készleten termék'][$filters['stock']] ?? null]">
                <x-slot:search><label for="warehouse-search" class="mb-1 block text-xs font-medium text-gray-600">Raktárak keresése</label>
                <x-listing-search :endpoint="route('warehouses.index')" :query="$filters['search']" id="warehouse-search" label="Raktárak keresése" placeholder="Raktár neve vagy címe…" filter-name="warehouse_id" :clear-filter-on-edit="true" results-label="Kereső raktárjavaslatai" count-label="raktárjavaslat" selection-hint="Enter: a kijelölt raktár megjelenítése" empty-hint="Nincs egyező raktárjavaslat. A megadott szövegre továbbra is kereshetsz." input-class="min-h-11" /></x-slot:search>
                <div class="min-w-0 max-w-full"><label for="warehouse-stock" class="mb-1 block text-xs font-medium text-gray-600">Készlet</label><select id="warehouse-stock" name="stock" class="min-h-10 max-min-h-10 w-full rounded-md border-gray-300 text-sm"><option value="">Összes raktár</option><option value="stocked" @selected($filters['stock'] === 'stocked')>Van készleten termék</option><option value="empty" @selected($filters['stock'] === 'empty')>Nincs készleten termék</option></select></div>
            </x-listing-toolbar>
        </form>

        <div data-listing-table class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="w-full text-left text-sm text-gray-600">
                <caption class="sr-only">Raktárak és készletösszesítések</caption>
                <thead class="border-b border-gray-200 bg-gray-50 text-xs text-gray-600">
                    <tr>
                        @foreach(\App\Queries\WarehouseListing::SORTS as $column => $label)
                            @php($active = $filters['sort_by'] === $column)
                            <x-listing-sort-heading :field="$column" :$label :sorts="\App\Queries\WarehouseListing::SORTS" :$filters data-listing-column="{{ $column }}" x-show="columnVisible('{{ $column }}')" class="px-3 py-2 {{ in_array($column, ['products_count', 'total_quantity'], true) ? 'text-right' : '' }}" />
                        @endforeach
                        <x-listing-column-heading actions />
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($warehouses as $warehouse)
                        <tr class="align-top hover:bg-gray-50" data-warehouse-id="{{ $warehouse->warehouse_id }}">
                            <td data-listing-column="warehouse_name" x-show="columnVisible('warehouse_name')" class="px-4 py-4"><a href="{{ route('warehouses.show', ['warehouse' => $warehouse, 'context' => $context]) }}" class="font-semibold text-gray-900 hover:text-indigo-600">{{ $warehouse->warehouse_name }}</a></td>
                            <td data-listing-column="location" x-show="columnVisible('location')" class="max-w-xs whitespace-pre-line px-3 py-3">{{ $warehouse->location ?: 'Nincs megadva' }}</td>
                            <td data-listing-column="products_count" x-show="columnVisible('products_count')" class="px-3 py-3 text-right tabular-nums">@include('warehouses.product-count')</td>
                            <td data-listing-column="total_quantity" x-show="columnVisible('total_quantity')" class="px-3 py-3 text-right tabular-nums">{{ number_format($warehouse->total_quantity, 0, ',', ' ') }} db @if($warehouse->total_quarantined > 0 || $warehouse->total_available === null || (int) $warehouse->total_available !== (int) $warehouse->total_quantity)<p class="mt-1 text-xs text-gray-500">Kiadható: {{ \App\Support\StockQuantity::format($warehouse->total_available) }} · <a href="{{ route('quality-returns.index', ['status' => 'open', 'warehouse_id' => $warehouse->warehouse_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ number_format($warehouse->total_quarantined, 0, ',', ' ') }} db</a></p>@endif</td>
                            <td data-listing-column="actions" x-show="columnVisible('actions')" class="px-1 py-2">@include('warehouses.actions', ['variant' => 'table'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" :colspan="visibleColumnCount()" role="status" class="px-4 py-12 text-center text-gray-500">Nincs a feltételeknek megfelelő raktár.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div data-listing-cards>
            @forelse($warehouses as $warehouse)
                <article data-warehouse-id="{{ $warehouse->warehouse_id }}" class="space-y-3 rounded-lg border border-gray-200 bg-white p-4">
                    <div class="flex items-start justify-between gap-3"><div class="min-w-0"><h3 class="break-words font-semibold text-gray-900"><a href="{{ route('warehouses.show', ['warehouse' => $warehouse, 'context' => $context]) }}">{{ $warehouse->warehouse_name }}</a></h3><p data-listing-column="location" x-show="columnVisible('location')" class="mt-1 whitespace-pre-line break-words text-sm text-gray-500">{{ $warehouse->location ?: 'Nincs megadva' }}</p></div>@include('warehouses.actions', ['variant' => 'card'])</div>
                    <dl class="grid grid-cols-2 gap-3 rounded-md bg-gray-50 p-3 text-sm"><div data-listing-column="products_count" x-show="columnVisible('products_count')"><dt class="text-xs text-gray-500">Készleten lévő termékfajták</dt><dd class="mt-1 font-medium tabular-nums">@include('warehouses.product-count')</dd></div><div data-listing-column="total_quantity" x-show="columnVisible('total_quantity')"><dt class="text-xs text-gray-500">Összkészlet</dt><dd class="mt-1 font-medium tabular-nums">{{ number_format($warehouse->total_quantity, 0, ',', ' ') }} db @if($warehouse->total_quarantined > 0 || $warehouse->total_available === null || (int) $warehouse->total_available !== (int) $warehouse->total_quantity)<span class="mt-1 block text-xs font-normal text-gray-500">Kiadható: {{ \App\Support\StockQuantity::format($warehouse->total_available) }} · <a href="{{ route('quality-returns.index', ['status' => 'open', 'warehouse_id' => $warehouse->warehouse_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ number_format($warehouse->total_quarantined, 0, ',', ' ') }} db</a></span>@endif</dd></div></dl>
                </article>
            @empty
                <p role="status" class="rounded-lg border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">Nincs a feltételeknek megfelelő raktár.</p>
            @endforelse
        </div>
        <x-listing-footer :rows="$warehouses" form="warehouse-filters" select-id="warehouse-per-page" />
        <p class="text-xs text-gray-500">A termékfajták száma a pozitív készletű termékeket jelenti. Az összkészlet az adott raktár fizikai mennyisége, az elkülönített készlettel együtt, az úton lévő áru nélkül. Kapcsolódó készletadat vagy bizonylat esetén a raktár nem törölhető.</p>
    </div>
</x-warehouse-layout>
