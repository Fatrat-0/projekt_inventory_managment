@inject('relocationPolicy', \App\Policies\WarehouseRelocationPolicy::class)
@php
    $params = array_replace($params, ['storage_context' => $storageContext]);
@endphp
<x-warehouse-layout :$warehouse :context="$params['context'] ?? ''" :detail-context="$params['detail_context'] ?? ''" :$storageContext>
    @php
        $kg = \App\Models\WarehouseLocation::formatWeight(...);
        $tones = ['critical' => 'bg-rose-100 text-rose-900', 'discrepancy' => 'bg-amber-100 text-amber-950', 'available' => 'bg-emerald-100 text-emerald-900', 'near' => 'bg-amber-100 text-amber-900',
            'full' => 'bg-rose-100 text-rose-900', 'blocked' => 'bg-slate-100 text-slate-800'];
        $columns = \App\Support\ListingColumns::forRoute('warehouses.locations.index');
        $sorts = \App\Http\Controllers\WarehouseLocationController::SORTS;
        $groups = ['systems' => 'Tárolórendszerek', 'unassigned' => 'Tárolórendszerhez nem rendelt tárhelyek'];
        $labels = ['search' => $filters['search'] ?? null, 'group' => $groups[$filters['group'] ?? ''] ?? null];
        $systemRecords = $systems->map(function ($system) use ($params, $summaries, $tones, $kg) {
            $capacity = $summaries[$system->id];
            return ['id' => 'system-'.$system->id, 'links' => ['code' => route('warehouses.storage-systems.show', $params + ['system' => $system->id])],
                'badges' => ['status' => $tones[$capacity['tone']]], 'values' => [
                    'code' => $system->displayCode(), 'name' => $system->name, 'kind' => $capacity['kindLabel'],
                    'location_count' => $system->locations_count, 'status' => \App\Support\WarehouseStorageOverview::STATES[$capacity['tone']],
                    'capacity' => $kg($capacity['free']).' kg',
                ]];
        });
        $locationSummaries = $locations->mapWithKeys(fn ($location) => [$location->id => \App\Support\WarehouseStorageOverview::location($location, collect())]);
        $locationRecords = $locations->map(fn ($location) => [
            'id' => 'location-'.$location->id, 'links' => ['code' => route('warehouses.locations.show', $params + ['warehouseLocation' => $location])],
            'badges' => ['status' => $tones[\App\Support\WarehouseStorageOverview::tone($locationSummaries[$location->id])]],
            'values' => ['code' => $location->code, 'name' => $location->name, 'kind' => \App\Models\WarehouseLocation::KINDS[$location->kind] ?? null,
                'capacity' => $kg($availability[$location->id]['weight']).' kg',
                'status' => \App\Support\WarehouseStorageOverview::STATES[\App\Support\WarehouseStorageOverview::tone($locationSummaries[$location->id])]],
        ]);
    @endphp
    <div data-standard-list data-listing-page="warehouse-storage" x-data="listingView('warehouse-storage', { defaultView: 'cards' })"
        :data-listing-view="viewMode" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" class="app-page space-y-4 py-4">
        <x-listing-heading title="Tárhelyek és kapacitás" :description="$warehouse->warehouse_name" :total="$systems->total() + $locations->total()">
            @if($canManage)
                <a href="{{ route('warehouses.floor-plan.show', $params + ['create' => 1]) }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700">Új tárolórendszer a tervrajzon</a>
            @endif
        </x-listing-heading>
        <x-operation-feedback />
        @if($unassignedIncoming && ($locations->total() || $systems->total()))
            <p class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                {{ $unassignedIncoming }} korábban indított átmozgatás érkezik tárhelyfoglalás nélkül. Átvétel után rendeld őket tárhelyhez.
            </p>
        @endif
        <form id="locations-filters" method="get" action="{{ route('warehouses.locations.index', $warehouse) }}">
            @foreach(\Illuminate\Support\Arr::except($params, ['warehouse', 'storage_context']) as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <x-listing-toolbar form="locations-filters" :$sorts :$filters :$labels :$columns>
                <x-slot:search>
                    <x-listing-search :endpoint="route('warehouses.locations.index', $warehouse)" :query="$filters['search'] ?? ''"
                        id="warehouse-storage-search" placeholder="Tárhelykód vagy megnevezés…" input-class="min-h-11" />
                </x-slot:search>
                <label class="block text-sm font-medium">Tárhelycsoport
                    <select name="group" class="mt-1 block min-h-11 w-full rounded-md border-gray-300 text-sm">
                        <option value="">Mindkét csoport</option>
                        @foreach($groups as $value => $label)<option value="{{ $value }}" @selected(($filters['group'] ?? null) === $value)>{{ $label }}</option>@endforeach
                    </select>
                </label>
            </x-listing-toolbar>
        </form>
        @if($systems->isNotEmpty())
            <x-listing-results :records="$systemRecords" :$sorts :$filters :$columns label="Tárolórendszerek" table-only />
        @endif
        @if($locations->isNotEmpty())
            <x-listing-results :records="$locationRecords" :$sorts :$filters :$columns label="Tárolórendszerhez nem rendelt tárhelyek" table-only :show-column-control="$systems->isEmpty()" />
        @endif
        @if($systems->isEmpty() && $locations->isEmpty())
            <x-listing-results :records="[]" :$sorts :$filters :$columns label="Tárhelyek és kapacitás" table-only>
                <x-slot:empty>
                    <p role="status" class="p-4 text-sm text-gray-600">Nincs a keresésnek megfelelő tárhely.</p>
                </x-slot:empty>
            </x-listing-results>
        @endif
        <div data-listing-cards class="warehouse-list-groups"><div class="min-w-0 space-y-3">

            @foreach($systems->getCollection()->chunkWhile(fn ($system, $key, $chunk) => $chunk->last()->zone_id === $system->zone_id) as $zoneSystems)
                <details open class="rounded-lg border border-gray-200 bg-white">
                    <summary class="cursor-pointer px-4 py-3 font-semibold">Zóna · {{ $zoneSystems->first()->zone->name }}</summary>
                    <div class="space-y-2 border-t border-gray-200 bg-gray-50 p-3">
                        @foreach($zoneSystems as $system)
                            @php
                                $systemParams = $params + ['system' => $system->id];
                                $capacity = $summaries[$system->id];
                            @endphp
                            <article data-listing-record="system-{{ $system->id }}" data-storage-summary class="flex min-w-0 flex-wrap items-start rounded-md border border-gray-200 bg-white">
                                <details x-data="warehouseCapacityTree" @toggle.self="if ($el.open && !failed) load()" data-capacity-url="{{ route('warehouses.storage-systems.capacity', $systemParams) }}" class="min-w-0 flex-1 basis-full sm:basis-0">
                                    <summary class="cursor-pointer break-words p-3 text-sm">
                                        <strong>{{ $system->displayCode() }}<span x-show="columnVisible('name')"> · {{ $system->name }}</span></strong>
                                        <span class="ml-1 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium {{ $tones[$capacity['tone']] }}">
                                            @if($capacity['loadDiscrepancy'])<x-icon name="warning" />@endif
                                            {{ \App\Support\WarehouseStorageOverview::STATES[$capacity['tone']] }}
                                        </span>
                                        <span class="mt-1 block text-xs text-gray-600" x-show="columnVisible('kind') || columnVisible('location_count')"><span x-show="columnVisible('kind')">{{ $capacity['kindLabel'] }}</span> <span x-show="columnVisible('location_count')"> @if($system->levels->isNotEmpty()){{ $system->levels->count() }} szint · @endif{{ $system->locations_count }} tárhely</span></span>
                                        <span class="mt-1 block text-xs text-gray-800">
                                            Kihasználtság foglalásokkal · {{ round($capacity['utilization']['weight'] * 100) }}% teherbírás
                                            @if($capacity['maxSlots'] !== null) · {{ round($capacity['utilization']['slots'] * 100) }}% raklaphely @endif
                                        </span>
                                        <span data-listing-column="capacity" x-show="columnVisible('capacity')" class="block text-xs font-medium text-gray-800">{{ $kg($capacity['free']) }} kg {{ $capacity['loadDiscrepancy'] ? 'új elhelyezésre használható' : 'szabad teherbírás' }}
                                            @if($capacity['maxSlots'] !== null) · {{ $capacity['freeSlots'] }} {{ $capacity['loadDiscrepancy'] ? 'használható' : 'szabad' }} raklaphely @endif
                                        </span>
                                        <span class="mt-1 inline-block text-xs font-medium text-indigo-700">Részletek</span>
                                    </summary>
                                    <div class="space-y-2 border-t border-gray-200 p-3">
                                        <p x-cloak x-show="loading" role="status" class="text-sm text-gray-600">Kapacitás betöltése…</p>
                                        <div x-cloak x-show="failed" class="text-sm text-rose-700">
                                            <p role="alert">A kapacitás betöltése sikertelen.</p>
                                            <button type="button" @click="load()" class="min-h-10 font-medium underline">Újrapróbálás</button>
                                        </div>
                                        <div x-ref="capacity"></div>
                                    </div>
                                </details>
                                <div class="flex flex-wrap gap-1 px-3 pb-2 sm:py-2">
                                    <a href="{{ route('warehouses.storage-systems.show', $systemParams) }}" class="inline-flex min-h-10 items-center rounded-md bg-indigo-50 px-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">Megnyitás</a>
                                    <a href="{{ route('warehouses.floor-plan.show', $systemParams) }}" class="inline-flex min-h-10 items-center rounded-md px-2 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Megjelenítés a tervrajzon</a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </details>
            @endforeach


            @if($locations->total())
                @php
                    $canRelocate = $relocationPolicy->canAccessWarehouse(auth()->user(), (int) $warehouse->getKey());
                @endphp
                <details @if(!$systems->total() || request()->has('location_page')) open @endif class="rounded-lg border border-gray-200 bg-white">
                    <summary class="cursor-pointer px-4 py-3 font-semibold">Tárolórendszerhez nem rendelt tárhelyek · {{ $locations->total() }}</summary>
                    <div class="space-y-2 border-t border-gray-200 p-3">
                        @foreach($locations as $location)
                            @php
                                $capacity = $availability[$location->id];
                                $tone = \App\Support\WarehouseStorageOverview::tone($locationSummaries[$location->id]);
                            @endphp
                            <details data-listing-record="location-{{ $location->id }}" class="rounded border border-gray-200">
                                <summary class="cursor-pointer break-words p-3 text-sm"><strong>{{ $location->code }}<span x-show="columnVisible('name')"> · {{ $location->name }}</span></strong>
                                    <span class="ml-1 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium {{ $tones[$tone] }}">
                                        @if($capacity['discrepancy_severity'])<x-icon name="warning" />@endif
                                        {{ \App\Support\WarehouseStorageOverview::STATES[$tone] }}
                                    </span>
                                </summary>
                                <div class="space-y-2 border-t border-gray-200 p-3">
                                    @include('warehouses.locations.capacity')
                                    @php($stored = $products->get($location->id, collect()))
                                    @include('warehouses.locations.stored-products')
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('warehouses.locations.show', $params + ['warehouseLocation' => $location]) }}" class="inline-flex min-h-10 items-center text-sm font-medium text-indigo-700 hover:underline">Tárhely adatlapja</a>
                                        @if($canRelocate && $location->active && $stored->isNotEmpty())
                                            <x-warehouse-relocate-from :$location :$params />
                                        @endif
                                    </div>
                                </div>
                            </details>
                        @endforeach

                    </div>
                </details>
            @endif
            @if(!$systems->total() && !$locations->total())
                <p class="rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-600">Ebben a raktárban még nincs beállított tárhely.</p>
            @endif
        </div>
        </div>
        <x-listing-footer :rows="$systems" form="locations-filters" select-id="locations-page-size" :sizes="[15, 24, 25, 50, 100]" />
        @if($locations->total())
            <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-gray-600">
                <span>Tárolórendszerhez nem rendelt tárhelyek · {{ $locations->firstItem() ?? 0 }}–{{ $locations->lastItem() ?? 0 }} / {{ $locations->total() }} találat</span>
                {{ $locations->links('pagination.inventory') }}
            </div>
        @endif
    </div>
</x-warehouse-layout>
