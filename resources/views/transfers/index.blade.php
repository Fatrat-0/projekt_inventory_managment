<x-transfer-layout>
    <div class="app-page py-4 space-y-4" data-standard-list data-listing-page="transfers" :data-listing-view="viewMode" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" x-data="listingView('transfers')">
        <x-listing-heading title="Átmozgatások" :rows="$transfers">
            @can('createAnyPlan', \App\Models\Shipment::class)
                <a href="{{ route('shipments.create') }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium">Új fuvar tervezése</a>
            @endcan
            @can('create', \App\Models\InventoryTransfer::class)
                <a href="{{ route('transfers.create', ['context' => $context]) }}" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white">+ Új átmozgatás</a>
            @endcan
        </x-listing-heading>
        <x-operation-feedback />
        <x-operation-status-filters :statuses="\App\Models\InventoryTransfer::STATUSES" :counts="$statusCounts" :filters="$filters" route="transfers.index" />
        <p class="text-sm text-gray-600">A szűrt tételekből úton: <strong class="text-amber-700">{{ number_format($pendingQuantity, 0, ',', ' ') }} db</strong></p>
        <form id="transfer-filters" method="GET" action="{{ route('transfers.index') }}">
            <x-listing-toolbar form="transfer-filters" :sorts="\App\Queries\TransferListing::SORTS" :$filters :labels="$labels">
                <x-slot:search><x-listing-search :endpoint="route('transfers.index')" :query="$filters['search']" id="transfer-search"
                        label="Átmozgatások keresése" placeholder="Termék, cikkszám, raktár vagy átmozgatás…" input-class="min-h-11" filter-name="product_id" results-label="Kereső termékjavaslatai"
                        empty-hint="Nincs egyező termékjavaslat. A megadott szövegre továbbra is kereshetsz."
                        more-hint="Az első 8 termék látható. Pontosítsd a keresést a további találatokhoz." /></x-slot:search>
                <div class="sm:col-span-2 lg:col-span-4"><x-listing-date-presets :presets="$datePresets" /></div>
                <div><label for="transfer-status" class="block text-xs text-gray-600 mb-1">Állapot</label><select id="transfer-status" x-ref="status" name="status" class="w-full rounded-md border-gray-300 text-sm"><option value="">Összes</option>@foreach(\App\Models\InventoryTransfer::STATUSES as $key => $label)<option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>@endforeach</select></div>
                <div><label for="transfer-product" class="block text-xs text-gray-600 mb-1">Termék</label><x-product-picker :products="$products" id="transfer-product" :value="$filters['product_id'] ?? ''" /></div>
                @foreach(['from_warehouse_id' => 'Forrásraktár', 'to_warehouse_id' => 'Célraktár'] as $key => $label)<div><label for="transfer-{{ $key }}" class="block text-xs text-gray-600 mb-1">{{ $label }}</label><select id="transfer-{{ $key }}" name="{{ $key }}" class="w-full rounded-md border-gray-300 text-sm"><option value="">Összes</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->warehouse_id }}" @selected((string)$filters[$key] === (string)$warehouse->warehouse_id)>{{ $warehouse->warehouse_name }}</option>@endforeach</select></div>@endforeach
                <div><label for="transfer-date-from" class="block text-xs text-gray-600 mb-1">Dátumtól</label><input id="transfer-date-from" x-ref="dateFrom" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="w-full rounded-md border-gray-300 text-sm"></div>
                <div><label for="transfer-date-to" class="block text-xs text-gray-600 mb-1">Dátumig (beleértve)</label><input id="transfer-date-to" x-ref="dateTo" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="w-full rounded-md border-gray-300 text-sm"></div>
                <p class="sm:col-span-2 lg:col-span-4 text-xs text-gray-500">A dátumszűrés az átmozgatás indításának idejére vonatkozik.</p>
            </x-listing-toolbar>
        </form>
        <div data-listing-table class="relative overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="w-full text-sm text-left text-gray-600"><thead class="bg-gray-50 text-xs uppercase"><tr>
                @foreach(\App\Queries\TransferListing::SORTS as $key => $label)<x-listing-sort-heading :field="$key" :$label :sorts="\App\Queries\TransferListing::SORTS" :$filters data-listing-column="{{ $key }}" x-show="columnVisible('{{ $key }}')" class="px-3 py-2 {{ $key === 'quantity' ? 'text-right' : '' }}" />@endforeach
                <th data-listing-column="route" x-show="columnVisible('route')" scope="col" class="px-4 py-3">Útvonal</th><x-listing-column-heading actions />
            </tr></thead><tbody class="divide-y divide-gray-100">@forelse($transfers as $transfer)<tr data-transfer-id="{{ $transfer->id }}" class="hover:bg-gray-50">
                <td data-listing-column="created_at" x-show="columnVisible('created_at')" class="px-4 py-3 whitespace-nowrap">{{ \App\Support\BusinessTime::format($transfer->created_at) }}</td>
                <td data-listing-column="product_name" x-show="columnVisible('product_name')" class="px-4 py-3 min-w-[180px]"><a href="{{ route('transfers.show', ['transfer' => $transfer, 'context' => $context]) }}" class="font-semibold text-gray-900 hover:text-indigo-600">{{ $transfer->product->product_name }}</a><p class="text-xs font-mono text-gray-500">{{ $transfer->product->sku }} · {{ $transfer->transfer_number }}</p></td>
                <td data-listing-column="quantity" x-show="columnVisible('quantity')" class="px-4 py-3 text-right whitespace-nowrap font-medium">{{ number_format($transfer->quantity, 0, ',', ' ') }} db</td>
                <td data-listing-column="status" x-show="columnVisible('status')" class="px-4 py-3"><span class="whitespace-nowrap rounded-md px-2 py-1 text-xs font-medium {{ match($transfer->status) { 'pending' => 'bg-amber-50 text-amber-800', 'completed' => 'bg-green-50 text-green-800', default => 'bg-gray-100 text-gray-600' } }}">{{ \App\Models\InventoryTransfer::STATUSES[$transfer->status] }}</span></td>
                <td data-listing-column="route" x-show="columnVisible('route')" class="px-4 py-3 min-w-[190px]">{{ $transfer->fromWarehouse->warehouse_name }} <span class="text-indigo-400">→</span> {{ $transfer->toWarehouse->warehouse_name }}</td>
                <td data-listing-column="actions" x-show="columnVisible('actions')" class="px-1 py-2">@include('transfers.list-actions', ['variant' => 'table'])</td>
            </tr>@empty
                <tr><td colspan="6" :colspan="visibleColumnCount()" role="status" class="p-10 text-center text-sm text-gray-500">Nincs a feltételeknek megfelelő átmozgatás.</td></tr>
            @endforelse</tbody></table>
        </div>
        @include('transfers.cards')
        <x-listing-footer :rows="$transfers" form="transfer-filters" select-id="transfer-per-page" :sizes="[10, 25, 50, 100]" />
    </div>
</x-transfer-layout>
