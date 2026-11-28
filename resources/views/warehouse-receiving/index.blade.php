<x-warehouse-task-layout>
    @php
        $statuses = ['pending' => 'Átvételre vár', 'partial' => 'Részben átvéve', 'received' => 'Teljesen átvéve'];
        $badge = ['pending' => 'bg-indigo-50 text-indigo-800', 'partial' => 'bg-amber-50 text-amber-900', 'received' => 'bg-emerald-50 text-emerald-800'];
        $sorts = \App\Services\ShipmentReceivingReader::RECEIVING_SORTS;

        $current = $filters['status'] ?? 'open';
        $quantity = fn ($value) => number_format($value, 0, ',', ' ').' db';
        $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->timezone('Europe/Budapest')->format('Y. m. d. H:i') : '—';
        $field = 'mt-1 min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
        $link = 'inline-flex min-h-11 items-center rounded-md px-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600';
        $columns = \App\Support\ListingColumns::forRoute('warehouse-receiving-pages');
        $listContext = \App\Support\ListingReturnContext::encode('warehouse-receiving-pages.index', array_replace($filters, ['page' => $stops->currentPage()]));
        $labels = [
            'search' => $filters['search'] ?? null,
            'warehouse_id' => $warehouses->firstWhere('warehouse_id', $filters['warehouse_id'] ?? null)?->warehouse_name,
            'status' => $current === 'all' ? 'Minden állapot' : ($statuses[$current] ?? null),
        ];
    @endphp
    <div data-standard-list data-listing-page="warehouse-receiving-pages" x-data="listingView('warehouse-receiving-pages')" :data-listing-view="viewMode"
        @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" class="app-page min-w-0 space-y-4 py-4" data-testid="receiving-queue">
        <x-listing-heading title="Átvételi feladatok" :rows="$stops" />

        <section aria-label="Érkező szállítmányok" class="space-y-3">
            <form id="receiving-filters" x-data method="get" action="{{ route('warehouse-receiving-pages.index') }}" aria-label="Átvételi feladatok szűrése">
            <x-listing-toolbar form="receiving-filters" :$sorts :$filters :$labels :$columns>
                <x-slot:search>
                    <div class="min-w-0 sm:col-span-2 xl:col-span-1">
                        <label for="receiving-search" class="block text-xs font-medium text-gray-700">Keresés</label>
                        <x-listing-search :endpoint="route('warehouse-receiving-pages.index')" :query="$filters['search'] ?? ''"
                            id="receiving-search" label="Keresés" placeholder="Fuvarazonosító, termék, SKU…"
                            selection-hint="Enter: a kijelölt javaslatra keresés" input-class="min-h-11" class="mt-1" />
                    </div>
                </x-slot:search>
                <label class="min-w-0">
                        <span class="block text-xs font-medium text-gray-700">Célraktár</span>
                        <select name="warehouse_id" class="{{ $field }} truncate">
                            <option value="">Minden jogosult raktár</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->warehouse_id }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $warehouse->warehouse_id)>{{ $warehouse->warehouse_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="min-w-0">
                        <span class="block text-xs font-medium text-gray-700">Átvételi állapot</span>
                        <select name="status" class="{{ $field }}">
                            @foreach (['open' => 'Nyitott feladatok', ...$statuses, 'all' => 'Minden állapot'] as $value => $label)
                                <option value="{{ $value }}" @selected($current === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
            </x-listing-toolbar>
            @if ($filterErrors->any())
                    <ul role="alert" class="mt-3 list-inside list-disc text-sm text-red-700">
                        @foreach ($filterErrors->all() as $message)<li>{{ $message }}</li>@endforeach
                    </ul>
                @endif
        </form>

            @php
                $records = $stops->map(function ($entry) use ($statuses, $badge, $quantity, $date, $listContext) {
                    $shipment = $entry['shipment'];
                    $stop = $entry['stop'];
                    $status = $stop['receiving_status'];
                    return [
                        'id' => $stop['id'], 'attributes' => ['data-testid' => 'receiving-stop-row'],
                        'links' => ['shipment_id' => route('warehouse-receiving-pages.show', ['shipment' => $shipment['id'], 'stop' => $stop['id'], 'list_context' => $listContext])],
                        'badges' => ['status' => $badge[$status]],
                        'values' => [
                            'shipment_id' => $shipment['shipment_number'], 'reference' => $shipment['reference'],
                            'origin_warehouse' => $shipment['origin_warehouse_name'], 'warehouse_name' => $stop['warehouse_name'],
                            'position' => $stop['position'], 'item_count' => $stop['item_count'].' tétel',
                            'received_quantity' => $quantity($stop['received_quantity']), 'remaining_quantity' => $quantity($stop['remaining_quantity']),
                            'status' => $statuses[$status], 'planned_departure_at' => $date($shipment['planned_departure_at'] ?? null),
                            'dispatched_at' => $date($entry['dispatch']['dispatched_at'] ?? null),
                        ],
                    ];
                });
            @endphp
            <x-listing-results :$records :$sorts :$filters :$columns label="Átvételi célmegállók">
                <x-slot:empty>
                    <div role="status" class="rounded-lg border border-gray-200 bg-white p-6 text-center text-sm text-gray-700">
                        @if ($stops->total())
                            <p>Ezen az oldalon nincs találat.</p>
                            <a class="{{ $link }}" href="{{ $stops->url(1) }}">Ugrás az első oldalra</a>
                        @elseif ($current === 'open' && !filled($filters['search'] ?? null) && !filled($filters['warehouse_id'] ?? null))
                            <p>Jelenleg nincs nyitott átvételi feladat a jogosult raktárakban.</p>
                            <a class="{{ $link }}" href="{{ route('warehouse-receiving-pages.index', ['status' => 'received']) }}">Teljesen átvett megállók</a>
                        @else
                            <p>Nincs a szűrésnek megfelelő célmegálló.</p>
                        @endif
                    </div>
                </x-slot:empty>
            </x-listing-results>
        </section>
        <x-listing-footer :rows="$stops" form="receiving-filters" select-id="receiving-filters-size" :sizes="[10, 15, 20, 25, 50, 100]" />
    </div>
</x-warehouse-task-layout>
