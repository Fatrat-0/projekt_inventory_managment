<x-transfer-layout>
    @php
        $statuses = \App\Support\TransferIntentDisplay::STATUS;
        $statusStyles = \App\Support\TransferIntentDisplay::STATUS_STYLE;
        $priorities = \App\Support\TransferIntentDisplay::PRIORITY;
        $filtered = collect($filters)->only(['search', 'status', 'priority', 'warehouse_id'])->filter()->isNotEmpty();
        $fieldClass = 'mt-1 min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
        $sorts = \App\Http\Controllers\TransferIntentPageController::SORTS;

        $columns = \App\Support\ListingColumns::forRoute('transfer-intent-pages');
        $quantity = fn ($value) => number_format($value, 0, ',', ' ').' db';
        $listContext = \App\Support\ListingReturnContext::encode('transfer-intent-pages.index', array_replace($filters, ['page' => $intents->currentPage()]));
        $labels = [
            'search' => $filters['search'] ?? null,
            'warehouse_id' => $warehouses->firstWhere('warehouse_id', $filters['warehouse_id'] ?? null)?->warehouse_name,
            'status' => $statuses[$filters['status'] ?? ''] ?? null,
            'priority' => $priorities[$filters['priority'] ?? ''] ?? null,
        ];
    @endphp
    <div data-standard-list data-listing-page="transfer-intent-pages" x-data="listingView('transfer-intent-pages')" :data-listing-view="viewMode"
        @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" class="app-page space-y-4 py-4" data-transfer-intent-list>
        <x-listing-heading title="Átmozgatási igények" :rows="$intents">
            <x-report-pdf id="intent-report-pdf" :url="route('reports.intents', $filters)" type="intents" title="Átmozgatási igénykimutatás előnézete" label="Igénykimutatás PDF" />
            @if ($canCreate)
                <a href="{{ route('transfer-intent-pages.create') }}" class="inline-flex min-h-11 items-center gap-2 rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">
                    <span aria-hidden="true">+</span> Új igény
                </a>
            @endif
        </x-listing-heading>

        <form id="intent-filters" method="GET" action="{{ route('transfer-intent-pages.index') }}" aria-label="Igények szűrése"
            x-data="{ loading: false }" @submit="loading = true" @pageshow.window="loading = false" :aria-busy="loading">
            <x-listing-toolbar form="intent-filters" :$sorts :$filters :$labels :$columns>
                <x-slot:search>
                    <div class="min-w-0">
                    <label for="intent-search" class="block text-xs font-medium text-gray-700">Keresés</label>
                    <x-listing-search :endpoint="route('transfer-intent-pages.index')" :query="$filters['search'] ?? ''"
                        id="intent-search" label="Keresés" placeholder="Termék, SKU, igényazonosító…"
                        selection-hint="Enter: a kijelölt javaslatra keresés" input-class="min-h-11" class="mt-1" />
                </div>
                </x-slot:search>
                <div class="min-w-0">
                    <label for="intent-filter-status" class="block text-xs font-medium text-gray-700">Állapot</label>
                    <select id="intent-filter-status" name="status" class="{{ $fieldClass }}">
                        <option value="">Minden állapot</option>
                        @foreach ($statuses as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? null) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="intent-filter-priority" class="block text-xs font-medium text-gray-700">Prioritás</label>
                    <select id="intent-filter-priority" name="priority" class="{{ $fieldClass }}">
                        <option value="">Minden prioritás</option>
                        @foreach ($priorities as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['priority'] ?? null) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="intent-filter-warehouse" class="block text-xs font-medium text-gray-700">Érintett raktár</label>
                    <select id="intent-filter-warehouse" name="warehouse_id" class="{{ $fieldClass }} truncate">
                        <option value="">Minden raktár</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->warehouse_id }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $warehouse->warehouse_id)>{{ $warehouse->warehouse_name }}</option>
                        @endforeach
                    </select>
                </div>
            </x-listing-toolbar>
            @if ($filterErrors->any())
                <ul role="alert" class="mt-3 list-inside list-disc text-sm text-red-700">
                    @foreach ($filterErrors->all() as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            @endif
        </form>

        @php
            $records = $intents->map(function ($intent) use ($statuses, $statusStyles, $priorities, $quantity, $listContext) {
                $url = route('transfer-intent-pages.show', ['transferIntent' => $intent, 'list_context' => $listContext]);
                return [
                    'id' => $intent->id,
                    'links' => ['reference' => $url, 'product_name' => $url],
                    'badges' => ['status' => $statusStyles[$intent->status], 'priority' => $intent->priority === 'normal' ? '' : 'bg-red-50 text-red-800'],
                    'values' => [
                        'reference' => $intent->reference, 'product_name' => $intent->product->product_name, 'sku' => $intent->product->sku,
                        'from_warehouse' => $intent->fromWarehouse->warehouse_name, 'to_warehouse' => $intent->toWarehouse->warehouse_name,
                        'quantity' => $quantity($intent->quantity), 'status' => $statuses[$intent->status], 'priority' => $priorities[$intent->priority].' prioritás',
                        'created_at' => $intent->created_at->timezone('Europe/Budapest')->format('Y. m. d. H:i'),
                        'requested_arrival_at' => $intent->requested_arrival_at ? \App\Support\TransferIntentDisplay::requestedArrival($intent, compact: true) : null,
                    ],
                ];
            });
        @endphp
        <x-listing-results :$records :$sorts :$filters :$columns label="Átmozgatási igények">
            <x-slot:empty>
                <div role="status" class="rounded-lg border border-gray-200 bg-white p-8 text-center text-sm">
                    <p class="font-semibold text-gray-900">{{ $filtered ? 'Nincs a szűrésnek megfelelő igény.' : 'Nincs megjeleníthető igény.' }}</p>
                    @if ($filtered)
                        <a href="{{ route('transfer-intent-pages.index') }}" class="mt-2 inline-block text-indigo-700 hover:underline">Szűrők törlése</a>
                    @elseif ($intents->total() > 0)
                        <a href="{{ $intents->url(1) }}" class="mt-2 inline-block text-indigo-700 hover:underline">Első oldal</a>
                    @elseif ($canCreate)
                        <a href="{{ route('transfer-intent-pages.create') }}" class="mt-2 inline-block text-indigo-700 hover:underline">Új igény benyújtása</a>
                    @endif
                </div>
            </x-slot:empty>
        </x-listing-results>
        <x-listing-footer :rows="$intents" form="intent-filters" select-id="intent-filters-size" :sizes="[10, 15, 20, 25, 50, 100]" />
    </div>
</x-transfer-layout>
