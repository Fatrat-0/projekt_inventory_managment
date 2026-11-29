<x-warehouse-task-layout>
    @php
        $sorts = \App\Services\PutawayTaskListing::SORTS;

        $state = $filters['status'] ?? 'open';
        $states = ['open' => 'Nyitott feladatok', 'pending' => 'Betárolásra vár', 'partial' => 'Részben betárolva', 'completed' => 'Teljesen betárolva', 'all' => 'Összes állapot'];
        $field = 'min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
        $link = 'inline-flex min-h-11 items-center justify-center rounded-md px-3 py-2 text-center text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600';
        $receiptFilter = array_filter(\Illuminate\Support\Arr::only($filters, ['shipment_id', 'receipt_id']));
        $columns = \App\Support\ListingColumns::forRoute('warehouse-putaway-pages');
        $quantity = fn ($value) => number_format($value, 0, ',', ' ').' db';
        $listContext = \App\Support\ListingReturnContext::encode('warehouse-putaway-pages.index', array_replace($filters, ['page' => $items->currentPage()]));
        $labels = [
            'search' => $filters['search'] ?? null,
            'warehouse_id' => $warehouses->firstWhere('warehouse_id', $filters['warehouse_id'] ?? null)?->warehouse_name,
            'status' => $state === 'open' ? null : $states[$state],
            'origin' => ['manual' => 'Kézi bevételezés', 'shipment' => 'Fuvarátvétel'][$filters['origin'] ?? ''] ?? null,
        ];
    @endphp
    <div data-standard-list data-listing-page="warehouse-putaway-pages" x-data="listingView('warehouse-putaway-pages')" :data-listing-view="viewMode"
        @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" class="app-page space-y-4 py-4" data-putaway-list>
        <x-listing-heading title="Betárolási feladatok" :rows="$items" />

        <form id="putaway-filters" x-data method="GET" action="{{ route('warehouse-putaway-pages.index') }}" aria-label="Betárolási feladatok szűrése">
            @foreach($receiptFilter as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <x-listing-toolbar form="putaway-filters" :$sorts :$filters :$labels :$columns>
                <x-slot:search>
                    <div class="min-w-0">
                <label for="putaway-task-search" class="mb-1 block text-sm font-medium text-gray-800">Termék, cikkszám, igény vagy fuvar</label>
                <x-listing-search :endpoint="route('warehouse-putaway-pages.index')" :query="$filters['search'] ?? ''"
                    id="putaway-task-search" label="Termék, cikkszám, igény vagy fuvar" placeholder="Terméknév, cikkszám vagy MOZ-azonosító…"
                    selection-hint="Enter: a kijelölt javaslatra keresés" input-class="min-h-11" :max-length="100" />
            </div>
                </x-slot:search>
                <div class="min-w-0">
                <label for="putaway-task-warehouse" class="mb-1 block text-sm font-medium text-gray-800">Célraktár</label>
                <select id="putaway-task-warehouse" name="warehouse_id" class="{{ $field }}">
                    <option value="">Minden elérhető raktár</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->getKey() }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $warehouse->getKey())>{{ $warehouse->warehouse_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label for="putaway-task-status" class="mb-1 block text-sm font-medium text-gray-800">Állapot</label>
                <select id="putaway-task-status" name="status" class="{{ $field }}">
                    @foreach ($states as $value => $label)
                        <option value="{{ $value }}" @selected($state === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label for="putaway-task-origin" class="mb-1 block text-sm font-medium text-gray-800">Eredet</label>
                <select id="putaway-task-origin" name="origin" class="{{ $field }}">
                    <option value="">Minden eredet</option>
                    <option value="shipment" @selected(($filters['origin'] ?? '') === 'shipment')>Fuvarátvétel</option>
                    <option value="manual" @selected(($filters['origin'] ?? '') === 'manual')>Kézi bevételezés</option>
                </select>
            </div>
            </x-listing-toolbar>
            @if ($filterErrors->any())
                <p role="alert" class="text-sm text-red-800 sm:col-span-2 xl:col-span-5">{{ $filterErrors->first() }}</p>
            @endif
        </form>

        @if ($receiptFilter)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm text-indigo-950">
                @if (isset($receiptFilter['receipt_id']))
                    <p>Az <strong>#{{ $receiptFilter['receipt_id'] }}</strong> átvételi bizonylat tételei.</p>
                @else
                    <p>A kiválasztott fuvarhoz tartozó betárolások.</p>
                @endif
                <a href="{{ route('warehouse-putaway-pages.index', \Illuminate\Support\Arr::except($filters, ['shipment_id', 'receipt_id', 'page'])) }}" class="font-semibold underline underline-offset-2">Kapcsolt szűrés törlése</a>
            </div>
        @endif

        <section aria-label="Betárolási feladatok listája">
            @php
                $records = $items->map(fn ($row) => [
                    'id' => $row['origin'].'-'.$row['id'],
                    'attributes' => ['data-putaway-task-row' => '', 'data-origin' => $row['origin']],
                    'links' => ['product_name' => $row['url'].'?'.http_build_query(['list_context' => $listContext]), 'reference' => $row['reference_url']],
                    'values' => [
                        'product_name' => $row['product_name'], 'sku' => $row['sku'], 'origin' => $row['origin_label'],
                        'reference' => implode(' · ', array_filter([$row['reference_number'], $row['intent_reference'],
                            $row['receipt_id'] ? 'Átvétel #'.$row['receipt_id'].' · Tétel #'.$row['id'] : null])),
                        'warehouse_name' => $row['warehouse_name'], 'received_quantity' => $quantity($row['received_quantity']),
                        'placed_quantity' => $quantity($row['placed_quantity']), 'pending_putaway_quantity' => $quantity($row['pending_putaway_quantity']),
                        'received_at' => \Illuminate\Support\Carbon::parse($row['received_at'])->timezone('Europe/Budapest')->format('Y. m. d. H:i'),
                        'status' => $states[$row['status']],
                    ],
                ]);
            @endphp
            <x-listing-results :$records :$sorts :$filters :$columns label="Betárolási feladatok">
                <x-slot:empty>
                    <p class="rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-700">
                        {{ $state === 'open' && empty($filters['search']) ? 'A kiválasztott raktárakban jelenleg nincs betárolásra váró átvett készlet.' : 'A szűrésnek megfelelő átvételi tétel nem található.' }}
                        @if ($state !== 'completed')
                            <a href="{{ route('warehouse-putaway-pages.index', array_merge($receiptFilter, ['status' => 'completed'])) }}" class="font-semibold text-indigo-700 underline underline-offset-2">Betárolt tételek megtekintése</a>
                        @endif
                    </p>
                </x-slot:empty>
            </x-listing-results>
        </section>
        <x-listing-footer :rows="$items" form="putaway-filters" select-id="putaway-filters-size" :sizes="[10, 15, 20, 25, 50, 100]" />
    </div>
</x-warehouse-task-layout>
