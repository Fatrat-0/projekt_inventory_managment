@inject('relocationPolicy', \App\Policies\WarehouseRelocationPolicy::class)
@php($baseParams = ['warehouse' => $warehouse] + ($context !== '' ? ['context' => $context] : []))
<x-warehouse-layout :$warehouse :$context :$detailContext>
    <div class="app-page space-y-4 py-4">
        <a href="{{ $returnUrl }}" class="text-sm text-gray-500 hover:text-indigo-600">← Raktárak</a>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0"><h1 class="break-words text-xl font-bold text-gray-900">{{ $warehouse->warehouse_name }}</h1><p class="mt-1 whitespace-pre-line break-words text-sm text-gray-500">{{ $warehouse->location ?: 'Cím nincs megadva' }}</p></div>
            <div class="flex flex-wrap gap-2">
                @if($relocationPolicy->canAccessWarehouse(auth()->user(), (int) $warehouse->getKey()))
                    <a href="{{ route('warehouses.relocations.create', $baseParams + ['detail_context' => $detailContext]) }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">+ Új áthelyezés</a>
                @endif
                @if($readAccess?->values() ?? in_array(auth()->user()->role, ['admin','manager'], true))
                    @include('warehouses.inventory-pdf')
                @endif
                @can('configure-warehouse', $warehouse)<a href="{{ route('warehouses.edit', $baseParams + ['from' => 'details', 'detail_context' => $detailContext]) }}" class="inline-flex min-h-11 items-center rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium hover:bg-gray-50">Raktár szerkesztése</a>@endcan
            </div>
        </div>
        <x-operation-feedback />
        @if($loadChecks)
            <a href="{{ route('warehouses.load-checks.index', $baseParams + ['detail_context' => $detailContext]) }}"
               class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm hover:border-indigo-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600">
                <span class="font-semibold text-indigo-700">Terhelésellenőrzések megnyitása</span>
                <span class="flex flex-wrap gap-x-3 gap-y-1 text-gray-700">
                    <span>{{ $loadChecks['pending'] }} ellenőrzésre vár</span>
                    <span @class(['font-semibold text-amber-900' => $loadChecks['discrepancy_open'] > 0])>{{ $loadChecks['discrepancy_open'] }} nyitott eltérés</span>
                </span>
            </a>
        @endif
        <section aria-label="Raktári összesítők" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-lg border border-gray-200 bg-white p-4"><p class="text-xs text-gray-500">Helyi készlet</p><p class="mt-2 text-2xl font-semibold tabular-nums text-gray-900" data-summary="local">{{ number_format($stockTotals->quantity, 0, ',', ' ') }} <span class="text-sm font-normal">db</span></p><p class="mt-1 text-xs text-gray-500">Jelenleg ebben a raktárban</p>@if($stockTotals->total_quarantined > 0 || $stockTotals->total_available === null || (int) $stockTotals->total_available !== (int) $stockTotals->quantity)<p class="mt-1 text-xs text-gray-500">Kiadható: {{ \App\Support\StockQuantity::format($stockTotals->total_available) }} · <a href="{{ route('quality-returns.index', ['status' => 'open', 'warehouse_id' => $warehouse->warehouse_id]) }}" data-quality-link class="font-medium text-indigo-600 underline hover:text-indigo-800">Elkülönítve: {{ number_format($stockTotals->total_quarantined, 0, ',', ' ') }} db</a></p>@endif</div>
            <a href="{{ route('warehouses.show', $baseParams + ['stock' => 'positive']) }}#local-stock" class="rounded-lg border border-gray-200 bg-white p-4 hover:border-indigo-300"><p class="text-xs text-gray-500">Készleten lévő termékfajták</p><p class="mt-2 text-2xl font-semibold tabular-nums text-indigo-600" data-summary="products">{{ number_format($stockTotals->products_count, 0, ',', ' ') }}</p><p class="mt-1 text-xs text-gray-500">Helyi terméklista megnyitása</p></a>
            @foreach(['incoming' => ['Beérkező, úton', $incomingTotals, 'to_warehouse_id', 'Átvételig nincs a helyi készletben'], 'outgoing' => ['Kimenő, úton', $outgoingTotals, 'from_warehouse_id', 'Már levonva a helyi készletből']] as $key => [$label, $totals, $filter, $hint])
                <div class="rounded-lg border border-gray-200 bg-white p-4"><p class="text-xs text-gray-500">{{ $label }}</p><p class="mt-2 text-2xl font-semibold tabular-nums text-indigo-600" data-summary="{{ $key }}">{{ number_format($totals->quantity, 0, ',', ' ') }} <span class="text-sm font-normal">db</span></p><p class="mt-1 text-xs text-gray-500">{{ $totals->transfer_count }} tétel · {{ $hint }}</p>
                    <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-indigo-700">
                        <a href="{{ route('transfers.index', [$filter => $warehouse->warehouse_id, 'status' => 'pending']) }}" class="underline">Korábbi átmozgatások</a>
                        @if($key === 'incoming')
                            @can('viewAnyReceiving', \App\Models\Shipment::class)<a class="underline" href="{{ route('warehouse-receiving-pages.index', ['warehouse_id' => $warehouse->getKey()]) }}">Fuvaros átvétel</a>@endcan
                        @else
                            @can('viewAnyPlan', \App\Models\Shipment::class)<a class="underline" href="{{ route('shipments.index') }}">Fuvarok</a>@endcan
                        @endif
                    </div>
                </div>
            @endforeach
        </section>
        <p class="text-xs text-gray-500">Az összesítők a teljes raktárra vonatkoznak, a terméklista alábbi szűrésétől függetlenül.</p>
        <section id="local-stock" aria-labelledby="local-stock-title" class="space-y-4 scroll-mt-4">
            <h3 id="local-stock-title" class="font-semibold text-gray-900">Helyi készlet <span class="text-sm font-normal text-gray-500">{{ $stocks->total() }} termékfajta</span></h3>
            <form id="local-stock-filters" method="GET" action="{{ route('warehouses.show', $warehouse) }}#local-stock" class="flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
                @if($context !== '')<input type="hidden" name="context" value="{{ $context }}">@endif
                <input type="hidden" name="sort_by" value="{{ $filters['sort_by'] }}">
                <input type="hidden" name="sort_dir" value="{{ $filters['sort_dir'] }}">
                <input type="hidden" name="product_id" value="{{ $filters['product_id'] }}">
                <div class="min-w-0 flex-1 basis-56"><label for="local-product-search" class="mb-1 block text-xs font-medium text-gray-600">Helyi termékek keresése</label><x-listing-search :items="$suggestions" :query="$filters['search']" id="local-product-search" label="Helyi termékek keresése" placeholder="Terméknév vagy cikkszám…" filter-name="product_id" :clear-filter-on-edit="true" results-label="Helyi termékjavaslatok" selection-hint="Enter: a kijelölt helyi termék megjelenítése" /></div>
                <div><label for="local-stock-status" class="mb-1 block text-xs font-medium text-gray-600">Készlet</label><select id="local-stock-status" name="stock" onchange="this.form.requestSubmit()" class="rounded-md border-gray-300 text-sm">@foreach(['positive' => 'Pozitív készlet', 'zero' => 'Nulla készlet', 'quarantined' => 'Elkülönített készlet', 'all' => 'Összes készletsor'] as $value => $label)<option value="{{ $value }}" @selected($filters['stock'] === $value)>{{ $label }}</option>@endforeach</select></div>
                <div class="md:hidden"><label for="local-stock-sort" class="mb-1 block text-xs font-medium text-gray-600">Rendezés</label><select id="local-stock-sort" onchange="this.form.elements.namedItem('sort_by').value=this.value; this.form.requestSubmit()" class="rounded-md border-gray-300 text-sm">@foreach(\App\Queries\WarehouseStockListing::SORTS as $value => $label)<option value="{{ $value }}" @selected($filters['sort_by'] === $value)>{{ $label }}</option>@endforeach</select></div>
                <div class="md:hidden"><label for="local-stock-direction" class="mb-1 block text-xs font-medium text-gray-600">Irány</label><select id="local-stock-direction" onchange="this.form.elements.namedItem('sort_dir').value=this.value; this.form.requestSubmit()" class="rounded-md border-gray-300 text-sm"><option value="asc" @selected($filters['sort_dir'] === 'asc')>Növekvő</option><option value="desc" @selected($filters['sort_dir'] === 'desc')>Csökkenő</option></select></div>
                @if($filters['search'] !== '' || $filters['product_id'] !== '' || $filters['stock'] !== 'positive')<a href="{{ route('warehouses.show', $baseParams + ['sort_by' => $filters['sort_by'], 'sort_dir' => $filters['sort_dir'], 'per_page' => $filters['per_page']]) }}#local-stock" class="py-2 text-sm text-gray-600 underline">Készletszűrők törlése</a>@endif
            </form>
            @if($selectedProduct)<a href="{{ request()->fullUrlWithQuery(['product_id' => null, 'page' => null]) }}#local-stock" aria-label="Kiválasztott helyi termék szűrésének törlése" class="inline-block rounded-md border border-indigo-100 bg-indigo-50 px-2 py-1 text-xs text-indigo-800">Termék: {{ $selectedProduct->product_name }} · {{ $selectedProduct->sku }} ×</a>@endif
            @include('warehouses.local-stock')
            <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-gray-600"><div class="flex flex-wrap items-center gap-3"><span>{{ $stocks->firstItem() ?? 0 }}–{{ $stocks->lastItem() ?? 0 }} / {{ $stocks->total() }} találat</span><label for="local-stock-per-page" class="sr-only">Helyi találatok oldalanként</label><select id="local-stock-per-page" name="per_page" form="local-stock-filters" onchange="this.form.requestSubmit()" class="rounded-md border-gray-300 text-sm">@foreach([15,25,50,100] as $size)<option value="{{ $size }}" @selected($filters['per_page'] === $size)>{{ $size }} / oldal</option>@endforeach</select></div>{{ $stocks->fragment('local-stock')->links('pagination.inventory') }}</div>
            <p class="text-xs text-gray-500">A mennyiségek kizárólag erre a raktárra vonatkoznak. A helyi készlet az elkülönített árut is tartalmazza; csak a kiadható rész használható fel. Az Összes készletsor nézet a nulla mennyiségű sorokat is megmutatja; készletsor nélküli termékeket nem tartalmaz.</p>
        </section>
        <div class="grid gap-5 lg:grid-cols-2">
            @include('warehouses.transit', ['direction' => 'incoming', 'transfers' => $incoming, 'totals' => $incomingLegacyTotals])
            @include('warehouses.transit', ['direction' => 'outgoing', 'transfers' => $outgoing, 'totals' => $outgoingLegacyTotals])
        </div>
        <section aria-labelledby="recent-movements-title" class="space-y-3 rounded-lg border border-gray-200 bg-white p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2"><h3 id="recent-movements-title" class="font-semibold text-gray-900">Legutóbbi készletmozgások</h3><a href="{{ route('movements.index', ['warehouse_id' => $warehouse->warehouse_id]) }}" class="text-sm text-indigo-600 hover:underline">Teljes mozgásnapló</a></div>
            <ul class="divide-y divide-gray-100">@forelse($movements as $movement)<li class="flex flex-wrap items-center gap-3 py-3"><div class="min-w-0 flex-1"><a href="{{ route('movements.show', $movement) }}" class="text-xs font-medium text-indigo-600 hover:underline">{{ $movement->movement_number }}</a><p class="break-words text-sm text-gray-900">{{ $movement->product->product_name }}</p><p class="text-xs text-gray-500">{{ \App\Support\BusinessTime::format($movement->created_at) }} · {{ $movement->user->name }}</p></div><span class="whitespace-nowrap text-sm font-medium {{ $movement->type === 'in' ? 'text-green-700' : 'text-red-700' }}">{{ $movement->type === 'in' ? '+' : '−' }}{{ number_format($movement->quantity, 0, ',', ' ') }} db</span></li>@empty<li class="py-4 text-sm text-gray-500">Ebben a raktárban még nincs készletmozgás.</li>@endforelse</ul>
        </section>
    </div>
</x-warehouse-layout>
