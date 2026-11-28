<x-warehouse-layout :$warehouse :context="$moduleContext['context'] ?? ''" :detail-context="$moduleContext['detail_context'] ?? ''">
    @php
        $index = $warehouse ? route('warehouses.relocations.index', $warehouse) : route('warehouse-relocation-pages.index');
        $entryWarehouse = $warehouse ?? $warehouses->firstWhere('warehouse_id', $filters['warehouse_id'] ?? null);
        $new = $entryWarehouse ? route('warehouses.relocations.create', ['warehouse' => $entryWarehouse] + $moduleContext) : route('warehouse-relocation-pages.create');
        $columns = \App\Support\ListingColumns::forRoute('warehouse-relocation-pages');
        if ($warehouse) $columns = array_values(array_filter($columns, fn ($column) => $column['key'] !== 'warehouse_name'));
        $quantity = fn ($value) => number_format($value, 0, ',', ' ').' db';
        $listContext = \App\Support\ListingReturnContext::encode($warehouse ? 'warehouses.relocations.index' : 'warehouse-relocation-pages.index',
            array_replace($filters, $moduleContext, $warehouse ? ['warehouse' => $warehouse->getKey()] : [], ['page' => $rows->currentPage()]));
        $labels = [
            'search' => $filters['search'] ?? null,
            'warehouse_id' => $warehouse ? null : $warehouses->firstWhere('warehouse_id', $filters['warehouse_id'] ?? null)?->warehouse_name,
            'product_id' => isset($filters['product_id']) ? 'Termék #'.$filters['product_id'] : null,
        ];
    @endphp
    <div data-standard-list data-listing-page="warehouse-relocation-pages" x-data="listingView('warehouse-relocation-pages')" :data-listing-view="viewMode"
        @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" class="app-page space-y-4 py-4 [overflow-wrap:anywhere]">
        <x-listing-heading :$columns title="Áthelyezési előzmények" :rows="$rows" :description="$warehouse?->warehouse_name">
            <a href="{{ $new }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">+ Új áthelyezés</a>
        </x-listing-heading>

        <form id="relocation-filters" x-data method="GET" action="{{ $index }}" aria-label="Áthelyezések szűrése">
            @foreach($moduleContext as $key => $token)<input type="hidden" name="{{ $key }}" value="{{ $token }}">@endforeach
            @if(isset($filters['product_id']))<input type="hidden" name="product_id" value="{{ $filters['product_id'] }}">@endif
            <x-listing-toolbar form="relocation-filters" :$sorts :$filters :$labels :$columns>
                <x-slot:search>
                    <div class="min-w-0">
                <label for="relocation-history-search" class="mb-1 block text-sm font-medium text-gray-800">Keresés</label>
                <x-listing-search :endpoint="$index" :query="$filters['search'] ?? ''" id="relocation-history-search"
                    placeholder="REK-azonosító, termék, SKU vagy rekesz…" input-class="min-h-11" :max-length="100" />
            </div>
                </x-slot:search>
                @unless($warehouse)
            <div class="min-w-0">
                <label for="relocation-history-warehouse" class="mb-1 block text-sm font-medium text-gray-800">Raktár</label>
                <select id="relocation-history-warehouse" name="warehouse_id" class="min-h-11 w-full min-w-0 truncate rounded-md border-gray-300 text-sm">
                    <option value="">Minden jogosult raktár</option>
                    @foreach($warehouses as $option)
                        <option value="{{ $option->warehouse_id }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $option->warehouse_id)>{{ $option->warehouse_name }}</option>
                    @endforeach
                </select>
            </div>
            @endunless
            </x-listing-toolbar>
            </form>

        @php
            $records = $rows->map(fn ($row) => [
                'id' => $row->id, 'attributes' => ['data-relocation-row' => ''],
                'links' => ['reference' => route('warehouses.relocations.show', ['warehouse' => $row->warehouse_id, 'relocation' => $row, 'list_context' => $listContext] + $moduleContext)],
                'values' => [
                    'reference' => $row->reference, 'product_name' => $row->product_name, 'sku' => $row->sku, 'warehouse_name' => $row->warehouse_name,
                    'from_location_code' => $row->from_location_code, 'to_location_code' => $row->to_location_code, 'quantity' => $quantity($row->quantity),
                    'actor_name' => $row->actor_name, 'relocated_at' => $row->relocated_at->timezone('Europe/Budapest')->format('Y. m. d. H:i'),
                ],
            ]);
        @endphp
        <x-listing-results :$records :$sorts :$filters :$columns label="Áthelyezési előzmények">
            <x-slot:empty>
                <p class="rounded-lg border border-gray-200 bg-white p-6 text-center text-sm text-gray-700">A megadott feltételekkel nincs megjeleníthető áthelyezés.</p>
            </x-slot:empty>
        </x-listing-results>
        <x-listing-footer :rows="$rows" form="relocation-filters" select-id="relocation-filters-size" :sizes="[10, 15, 20, 25, 50, 100]" />
    </div>
</x-warehouse-layout>
