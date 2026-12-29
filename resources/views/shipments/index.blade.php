<x-transfer-layout>
    @php
        $field = 'mt-1 min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500';
        $primary = 'inline-flex min-h-11 items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600';
        $statuses = \App\Models\Shipment::STATUSES;
        $sorts = \App\Services\ShipmentPlanReader::SORTS;

        $filtered = filled($filters['search'] ?? null) || filled($filters['origin_warehouse_id'] ?? null) || filled($filters['status'] ?? null);
        $columns = \App\Support\ListingColumns::forRoute('shipment-plans');
        $quantity = fn ($value) => number_format($value, 0, ',', ' ').' db';
        $listContext = \App\Support\ListingReturnContext::encode('shipments.index', array_replace($filters, ['page' => $plans->currentPage()]));
        $labels = [
            'search' => $filters['search'] ?? null,
            'origin_warehouse_id' => $warehouses->firstWhere('warehouse_id', $filters['origin_warehouse_id'] ?? null)?->warehouse_name,
            'status' => $statuses[$filters['status'] ?? ''] ?? null,
        ];
    @endphp
    <div data-standard-list data-listing-page="shipment-plans" x-data="listingView('shipment-plans')" :data-listing-view="viewMode"
        @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" class="app-page min-w-0 space-y-4 py-4" data-shipment-plan-list>
        <x-listing-heading :$columns title="Fuvarok és szállítmányok" :rows="$plans">
            @if ($canCreate && ($plans->isNotEmpty() || $filtered))
                <a href="{{ route('shipments.create') }}" class="{{ $primary }}">Új fuvar tervezése</a>
            @endif
        </x-listing-heading>

        @if ($filterErrors)
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                @foreach ($filterErrors as $message)<p>{{ $message }}</p>@endforeach
                <a href="{{ route('shipments.index') }}" class="font-semibold underline">Alaphelyzet visszaállítása</a>
            </div>
        @endif

        <form id="shipment-filters" method="get" action="{{ route('shipments.index') }}" aria-label="Fuvarlista szűrése">
            <x-listing-toolbar form="shipment-filters" :$sorts :$filters :$labels :$columns>
                <x-slot:search>
                    <div class="min-w-0 sm:col-span-2 xl:col-span-1">
                        <label for="plan-search" class="block text-sm font-medium text-gray-700">Fuvarok keresése</label>
                        <x-listing-search :endpoint="route('shipments.index')" :query="$filters['search'] ?? ''"
                            id="plan-search" label="Fuvarok keresése" placeholder="Azonosító, hivatkozás, raktár…"
                            selection-hint="Enter: a kijelölt javaslatra keresés" input-class="min-h-11" class="mt-1" />
                    </div>
                </x-slot:search>
                <div class="min-w-0">
                        <label for="plan-origin" class="block text-sm font-medium text-gray-700">Induló raktár</label>
                        <select id="plan-origin" name="origin_warehouse_id" class="{{ $field }} truncate">
                            <option value="">Minden induló raktár</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->warehouse_id }}" @selected((string) ($filters['origin_warehouse_id'] ?? '') === (string) $warehouse->warehouse_id)>{{ $warehouse->warehouse_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label for="plan-status" class="block text-sm font-medium text-gray-700">Állapot</label>
                        <select id="plan-status" name="status" class="{{ $field }}">
                            <option value="">Minden állapot</option>
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
            </x-listing-toolbar>
            </form>

        <section aria-label="Fuvarlista" class="min-w-0">
            @php
                $date = fn ($value) => $value ? \App\Support\BusinessTime::format(\Carbon\CarbonImmutable::parse($value, 'UTC')) : null;
                $records = $plans->map(function ($plan) use ($statuses, $date, $listContext) {
                    $url = route('shipments.show', ['shipment' => $plan['id'], 'list_context' => $listContext]);
                    return [
                        'id' => $plan['id'], 'attributes' => ['data-plan-id' => $plan['id']],
                        'links' => ['id' => $url, 'reference' => $url],
                        'alerts' => ['dates' => [...$plan['arrival_warnings'], ...($plan['departure_delay'] ? [$plan['departure_delay']] : [])]],
                        'badges' => [
                            'stock_progress' => $plan['stock_ready'] ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900',
                            'transport_progress' => $plan['transport_ready'] ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900',
                        ],
                        'values' => [
                            'id' => $plan['shipment_number'], 'reference' => $plan['reference'], 'origin_warehouse' => $plan['origin_warehouse_name'],
                            'stop_count' => $plan['stop_count'], 'assignment_count' => $plan['assignment_count'], 'vehicle_label' => $plan['vehicle_display'],
                            'status' => $statuses[$plan['status']], 'planned_departure_at' => $date($plan['planned_departure_at']),
                            'dispatched_at' => $date($plan['dispatched_at'] ?? null), 'created_at' => $date($plan['created_at']),
                            'stock_progress' => match (true) {
                                $plan['stock_status'] === 'dispatched' => 'Feladva',
                                $plan['assignment_count'] === 0 => 'Nincs hozzárendelt igény',
                                default => $plan['stock_ready_count'].' / '.$plan['assignment_count'].' összekészítve',
                            },
                            'transport_progress' => $plan['transport_status'] === 'dispatched' || $plan['transport_ready'] ? 'Ellenőrizve' : 'Ellenőrzésre vár',
                        ],
                    ];
                });
            @endphp
            <x-listing-results :$records :$sorts :$filters :$columns label="Fuvarok">
                <x-slot:empty>
                    <div class="rounded-lg bg-white px-4 py-9 text-center">
                        <h2 class="font-semibold text-gray-900">
                            @if ($filtered) A szűrésnek megfelelő fuvar nem található.
                            @elseif ($plans->total()) Ezen az oldalon nincs fuvar.
                            @else Még nincs fuvarterv.
                            @endif
                        </h2>
                        @if ($filtered)
                            <a href="{{ route('shipments.index') }}" class="mt-3 inline-flex min-h-11 items-center text-sm font-semibold text-indigo-700 hover:underline">Összes fuvar megjelenítése</a>
                        @elseif ($plans->total())
                            <a href="{{ $plans->url(1) }}" class="mt-3 inline-flex min-h-11 items-center text-sm font-semibold text-indigo-700 hover:underline">Ugrás az első oldalra</a>
                        @elseif ($canCreate)
                            <p class="mt-1 text-sm text-gray-600">A tervezethez jóváhagyott átmozgatási igényeket rendelhetsz.</p>
                            <a href="{{ route('shipments.create') }}" class="{{ $primary }} mt-4">Új fuvar tervezése</a>
                        @endif
                    </div>
                </x-slot:empty>
            </x-listing-results>
        </section>

        <x-listing-footer :rows="$plans" form="shipment-filters" select-id="shipment-filters-size" :sizes="[10, 15, 20, 25, 50, 100]" />
    </div>
</x-transfer-layout>
