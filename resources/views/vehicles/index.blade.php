<x-transfer-layout>
    @php
        $sortColumns = \App\Queries\VehicleListing::SORTS;
        $config = [
            'canManage' => $canManageVehicles,
            'sortColumns' => $sortColumns,
            'filters' => $filters,
            'urls' => [
                'index' => route('shipment-plans.vehicles.index'),
                'update' => route('shipment-plans.vehicles.update', '__vehicle__'),
                'shipments' => route('shipment-plans.vehicles.shipments', '__vehicle__'),
            ],
        ];
        $field = 'block w-full min-w-0 rounded-md border-gray-300 text-sm text-gray-900 focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100';
        $secondary = 'inline-flex min-h-11 w-fit max-w-full items-center justify-center rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-800 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 disabled:opacity-50';
        $primary = 'inline-flex min-h-11 w-fit max-w-full items-center justify-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 disabled:opacity-50';
        $danger = 'inline-flex min-h-11 w-fit max-w-full items-center justify-center rounded-md bg-red-700 px-3 py-2 text-sm font-semibold text-white hover:bg-red-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 disabled:opacity-50';
        $dialog = 'm-auto max-h-[calc(100dvh-1.5rem)] w-[calc(100%-1.5rem)] overflow-y-auto rounded-lg border border-gray-200 bg-white p-4 text-gray-900 shadow-xl backdrop:bg-gray-900/55 sm:p-5 [overflow-wrap:anywhere]';
    @endphp

    <div class="app-page min-w-0 space-y-4 py-4" data-vehicle-registry data-standard-list data-listing-page="vehicles" :data-listing-view="viewMode"
         x-data="vehicleRegistry(@js($config))" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)"
         @popstate.window="restoreList()" @pageshow.window="if ($event.persisted) restoreList()">
        <x-listing-heading title="Járművek">
            <x-slot:count><span x-text="total + ' találat'"></span></x-slot:count>
            @if ($canManageVehicles)
                <button type="button" x-cloak class="{{ $primary }}" @click="openEditor()">Új jármű</button>
            @endif
        </x-listing-heading>
        <x-operation-feedback />
        @if ($canManageVehicles)
            <p class="text-sm text-gray-600">A járműnapló a létrehozástól védi a járműrekordot a törléstől. A használatból kivont járműveket a műveleti menüben inaktiválhatod. A kapcsolódó fuvarok megmaradnak.</p>
        @endif

        <form id="vehicle-filters" method="get" action="{{ route('vehicle-pages.index') }}" @submit.prevent="submitList($event)">
            <x-listing-toolbar form="vehicle-filters" :sorts="$sortColumns" :$filters>
                <x-slot:filterBadge><span x-cloak x-show="status !== 'active'" class="rounded bg-indigo-50 px-1.5 text-xs text-indigo-800">1</span></x-slot:filterBadge>
                <x-slot:search>
            <div class="relative min-w-0">
                <label for="vehicle-search" class="mb-1 block text-sm font-medium text-gray-800">Jármű keresése</label>
                <input id="vehicle-search" type="search" name="search" aria-label="Jármű keresése" x-ref="searchInput" x-model.fill="search" value="{{ $filters['search'] }}" maxlength="200" autocomplete="off"
                       @input="search = $event.target.value; if (!$event.isComposing) queueSearch()"
                       @compositionend="search = $event.target.value; queueSearch()"
                       placeholder="Megnevezés vagy rendszám…" class="{{ $field }} min-h-11 pr-10">
                <x-listing-search-submit />
            </div>
                </x-slot:search>
            @if ($canManageVehicles)
                <div class="min-w-0">
                    <label for="vehicle-filter-status" class="mb-1 block text-sm font-medium text-gray-800">Állapot</label>
                    <select id="vehicle-filter-status" name="status" class="{{ $field }}">
                        <option value="all" @selected($filters['status'] === 'all')>Összes</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktív</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Inaktív</option>
                    </select>
                </div>
            @endif
            </x-listing-toolbar>
        </form>
        <div x-cloak x-show="search || status !== 'active'" class="flex min-w-0 flex-wrap gap-2" aria-label="Aktív szűrők">
            <button type="button" x-show="search" @click="search = ''; applyFilters()"
                class="min-h-9 max-w-full rounded-md border border-indigo-100 bg-indigo-50 px-2.5 text-xs text-indigo-800 [overflow-wrap:anywhere] focus-visible:ring-2 focus-visible:ring-indigo-500">
                <span class="sr-only">Keresés törlése</span><span x-text="search"></span> <span aria-hidden="true">×</span>
            </button>
            <button type="button" x-show="status !== 'active'" @click="status = 'active'; applyFilters()"
                class="min-h-9 rounded-md border border-indigo-100 bg-indigo-50 px-2.5 text-xs text-indigo-800 focus-visible:ring-2 focus-visible:ring-indigo-500">
                <span class="sr-only">Állapotszűrés törlése</span><span x-text="status === 'inactive' ? 'Inaktív' : 'Összes állapot'"></span> <span aria-hidden="true">×</span>
            </button>
            <button type="button" @click="clearVehicleFilters()" class="min-h-9 px-1 text-sm text-gray-600 underline focus-visible:ring-2 focus-visible:ring-indigo-500">Szűrők törlése</button>
        </div>

        <p x-cloak x-show="notice" role="status" x-text="notice"
           class="rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 [overflow-wrap:anywhere]"></p>
        <p x-cloak x-show="loading" role="status" class="text-sm text-gray-600">Járművek betöltése…</p>
        <div x-cloak x-show="loadError" class="space-y-2 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950 [overflow-wrap:anywhere]">
            <p role="alert" x-text="loadError"></p>
            <button type="button" @click="loadVehicles()" class="{{ $secondary }}">Betöltés újrapróbálása</button>
        </div>
        <section x-cloak x-show="!loading && !loadError" aria-label="Járműlista">
            @include('vehicles.table')
            @include('vehicles.cards')
        </section>
        <div x-cloak x-show="!loading && !loadError" class="flex min-w-0 flex-wrap items-center justify-between gap-3 text-sm text-gray-600">
            <div class="flex flex-wrap items-center gap-3">
                <span aria-live="polite" class="tabular-nums" x-text="`${firstItem}–${lastItem} / ${total} találat`"></span>
                <label for="vehicle-per-page" class="sr-only">Találatok oldalanként</label>
                <select id="vehicle-per-page" x-model.number="pageSize" @change="pageSize = Number($event.target.value); applyFilters()" class="{{ $field }} !w-auto min-h-10">
                    @foreach([15, 25, 50, 100] as $size)<option value="{{ $size }}">{{ $size }} / oldal</option>@endforeach
                </select>
            </div>
            <nav x-show="lastPage > 1" aria-label="Lapozás" class="flex flex-wrap items-center gap-2">
                <button type="button" @click="goToPage(page - 1)" :disabled="page <= 1" class="{{ $secondary }}">Előző</button>
                <span aria-current="page" class="tabular-nums" x-text="`${page} / ${lastPage}. oldal`"></span>
                <button type="button" @click="goToPage(page + 1)" :disabled="page >= lastPage" class="{{ $secondary }}">Következő</button>
            </nav>
        </div>

        @if ($canManageVehicles)
            @include('vehicles.editor')
            @include('vehicles.transition')
        @endif
        @include('vehicles.related')
    </div>
</x-transfer-layout>
