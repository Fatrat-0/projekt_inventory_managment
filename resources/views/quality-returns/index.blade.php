<x-movement-layout>
    <div class="app-page space-y-4 py-4" @pageshow.window="if ($event.persisted) window.location.reload()"
        data-standard-list data-listing-page="quality-returns" :data-listing-view="viewMode" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" x-data="listingView('quality-returns')">
        <x-listing-heading title="Minősítési munkalista" description="Vevői visszáruk vizsgálata és az elkülönített készlet feldolgozása." :rows="$returns">
            <x-report-pdf id="quality-report-pdf" :url="route('reports.quality', $filters)" type="quality" title="Minősítési kimutatás előnézete" label="Minősítési PDF" />
        </x-listing-heading>
        <x-operation-feedback />
        <section aria-label="Minősítési összesítők" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach(['open' => ['Összes nyitott', 'open_count'], 'waiting' => ['Várakozik', 'waiting_count'], 'partial' => ['Részben minősítve', 'partial_count'], 'closed' => ['Lezárt', 'closed_count']] as $value => [$label, $key])
                <a href="{{ route('quality-returns.index', array_replace($filters, ['status' => $value])) }}"
                    @if($filters['status'] === $value) aria-current="page" @endif
                    class="rounded-lg border bg-white p-4 shadow-sm hover:border-indigo-400 {{ $filters['status'] === $value ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-gray-200' }}">
                    <span class="block text-xs font-medium text-gray-500">{{ $label }}</span><strong class="mt-2 block text-2xl tabular-nums text-gray-900">{{ number_format($summary[$key], 0, ',', ' ') }}</strong>
                    @if($value === 'open')<span class="mt-1 block text-xs text-amber-800">{{ number_format($summary['pending_quantity'], 0, ',', ' ') }} db vár minősítésre</span><span class="mt-1 block text-xs text-gray-500">Várakozó és részben minősített tételek</span>@endif
                </a>
            @endforeach
        </section>
        @if($summary['oldest_at'])<p class="text-xs text-gray-500">Legrégebbi nyitott beérkezés: {{ \App\Support\BusinessTime::format($summary['oldest_at']) }}. Az összesítők a kereséssel és a többi szűrővel egyező tételekre vonatkoznak.</p>@endif
        <form id="quality-filters" x-ref="filtersForm" method="GET" action="{{ route('quality-returns.index') }}">
            <input type="hidden" name="product_id" value="{{ $filters['product_id'] }}">
            <x-listing-toolbar form="quality-filters" :sorts="\App\Queries\ReturnQualityListing::SORTS" :$filters :labels="$filterLabels">
                <x-slot:search><x-listing-search :endpoint="route('quality-returns.index')" :query="$filters['search']" id="quality-search" label="Minősítések keresése" placeholder="Termék, cikkszám, partner, indok vagy MOZ-azonosító…" filter-name="product_id" :clear-filter-on-edit="true" results-label="Termékjavaslatok" input-class="min-h-11" /></x-slot:search>
                <div><label for="quality-status" class="mb-1 block text-xs font-medium text-gray-600">Állapot</label><select id="quality-status" x-ref="status" name="status" class="w-full rounded-md border-gray-300 text-sm">
                    @foreach(\App\Queries\ReturnQualityListing::STATUSES as $value => $label)<option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>@endforeach
                </select></div>
                <div><label for="quality-warehouse" class="mb-1 block text-xs font-medium text-gray-600">Raktár</label><select id="quality-warehouse" name="warehouse_id" class="w-full rounded-md border-gray-300 text-sm"><option value="">Összes raktár</option>
                    @foreach($warehouses as $warehouse)<option value="{{ $warehouse->warehouse_id }}" @selected((string)$filters['warehouse_id'] === (string)$warehouse->warehouse_id)>{{ $warehouse->warehouse_name }}</option>@endforeach
                </select></div>
                <div><label for="quality-partner" class="mb-1 block text-xs font-medium text-gray-600">Partner</label><select id="quality-partner" name="partner_id" class="w-full rounded-md border-gray-300 text-sm"><option value="">Összes partner</option>
                    @foreach($partners as $partner)<option value="{{ $partner->id }}" @selected((string)$filters['partner_id'] === (string)$partner->id)>{{ $partner->name }} · #{{ $partner->id }}{{ $partner->isArchived() ? ' · Archivált' : '' }}</option>@endforeach
                </select></div>
            </x-listing-toolbar>
        </form>
        <div data-listing-table class="relative overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
            <table class="w-full text-left text-sm text-gray-600"><thead class="border-b bg-gray-50 text-xs uppercase text-gray-600"><tr>
                @foreach(\App\Queries\ReturnQualityListing::SORTS as $key => $label)
                    @php
                        $direction = $filters['sort_by'] === $key && $filters['sort_dir'] === 'asc' ? 'desc' : 'asc';
                    @endphp
                    <x-listing-sort-heading :field="$key" :$label :sorts="\App\Queries\ReturnQualityListing::SORTS" :$filters data-listing-column="{{ $key }}" x-show="columnVisible('{{ $key }}')" class="px-3 py-2 {{ str_ends_with($key, '_quantity') ? 'text-right' : '' }}" />
                @endforeach
                <th data-listing-column="status" x-show="columnVisible('status')" scope="col" class="px-4 py-3">Állapot</th><x-listing-column-heading actions />
            </tr></thead><tbody class="divide-y divide-gray-100">
                @forelse($returns as $return)
                    @php
                        $status = \App\Queries\ReturnQualityListing::status($return);
                        $days = max(0, (int)\App\Support\BusinessTime::local($return->created_at)->startOfDay()->diffInDays(\App\Support\BusinessTime::local(now())->startOfDay(), false));
                        $detailUrl = route('movements.show', ['movement' => $return, 'context' => $listContext]);
                    @endphp
                    <tr data-quality-return-id="{{ $return->id }}" class="hover:bg-indigo-50/30">
                        <td data-listing-column="created_at" x-show="columnVisible('created_at')" class="whitespace-nowrap px-4 py-3">{{ \App\Support\BusinessTime::format($return->created_at) }}@if($status !== 'closed')<span class="mt-1 block text-xs text-gray-500">{{ $days === 0 ? 'Ma érkezett' : $days.' napja vár' }}</span>@endif</td>
                        <td data-listing-column="product_name" x-show="columnVisible('product_name')" class="min-w-[180px] max-w-xs px-4 py-3 break-all"><a href="{{ $detailUrl }}" class="block font-medium text-gray-900 hover:text-indigo-600">{{ $return->product->product_name }}</a><span class="mt-1 block font-mono text-xs text-gray-500">{{ $return->product->sku }}</span><a href="{{ $detailUrl }}" class="mt-1 block font-mono text-xs text-indigo-600 hover:underline">{{ $return->movement_number }}</a>@if($return->partner_name !== null)<span class="mt-1 block max-w-xs break-words text-xs text-gray-500">{{ $return->partner_name }}</span>@endif</td>
                        <td data-listing-column="warehouse_name" x-show="columnVisible('warehouse_name')" class="px-4 py-3 break-words">{{ $return->warehouse->warehouse_name }}</td>
                        @foreach(['original' => $return->quarantined_quantity, 'released' => $return->released_quantity, 'scrapped' => $return->scrapped_quantity, 'remaining' => $return->remaining_quantity] as $kind => $quantity)
                            <td data-listing-column="{{ $kind }}_quantity" x-show="columnVisible('{{ $kind }}_quantity')" data-quality-quantity="{{ $kind }}" class="whitespace-nowrap px-4 py-3 text-right tabular-nums {{ $kind === 'remaining' ? 'font-semibold text-amber-800' : '' }}">{{ number_format((int)$quantity, 0, ',', ' ') }} db</td>
                        @endforeach
                        <td data-listing-column="status" x-show="columnVisible('status')" class="px-4 py-3">@include('quality-returns.status')</td><td data-listing-column="actions" x-show="columnVisible('actions')" class="px-4 py-3"><a href="{{ $detailUrl }}{{ $status === 'closed' ? '' : '#return-quality' }}" class="whitespace-nowrap text-sm font-medium text-indigo-600 hover:underline">{{ $status === 'closed' ? 'Megtekintés' : 'Minősítés' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" :colspan="visibleColumnCount()" role="status" class="p-8 text-center text-gray-500">Nincs a szűrésnek megfelelő visszáru.</td></tr>
                @endforelse
            </tbody></table>
        </div>
        <div data-listing-cards>
            @forelse($returns as $return)
                @php
                    $status = \App\Queries\ReturnQualityListing::status($return);
                    $days = max(0, (int)\App\Support\BusinessTime::local($return->created_at)->startOfDay()->diffInDays(\App\Support\BusinessTime::local(now())->startOfDay(), false));
                    $detailUrl = route('movements.show', ['movement' => $return, 'context' => $listContext]);
                @endphp
                <article data-quality-return-id="{{ $return->id }}" class="space-y-3 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2"><a href="{{ $detailUrl }}" class="font-mono text-xs text-indigo-600">{{ $return->movement_number }}</a>@include('quality-returns.status')</div>
                    <div><h3 class="break-words font-semibold text-gray-900">{{ $return->product->product_name }}</h3><p class="mt-1 break-all font-mono text-xs text-gray-500">{{ $return->product->sku }}</p></div>
                    <p data-listing-column="warehouse_name" x-show="columnVisible('warehouse_name')" class="break-words text-sm text-gray-600">{{ $return->warehouse->warehouse_name }}@if($return->partner_name !== null)<span class="mt-1 block">{{ $return->partner_name }}</span>@endif</p>
                    <p data-listing-column="created_at" x-show="columnVisible('created_at')" class="text-xs text-gray-500">{{ \App\Support\BusinessTime::format($return->created_at) }} · {{ $status === 'closed' ? 'Lezárt' : ($days === 0 ? 'Ma érkezett' : $days.' napja vár') }}</p>
                    <dl class="grid grid-cols-2 gap-3 rounded-md bg-gray-50 p-3 text-sm">
                        @foreach(['original' => ['Eredeti', $return->quarantined_quantity], 'released' => ['Felszabadítva', $return->released_quantity], 'scrapped' => ['Selejtezve', $return->scrapped_quantity], 'remaining' => ['Hátralévő', $return->remaining_quantity]] as $kind => [$label, $quantity])
                            <div data-listing-column="{{ $kind }}_quantity" x-show="columnVisible('{{ $kind }}_quantity')"><dt class="text-xs text-gray-500">{{ $label }}</dt><dd data-quality-quantity="{{ $kind }}" class="mt-1 font-semibold tabular-nums {{ $kind === 'remaining' ? 'text-amber-800' : 'text-gray-900' }}">{{ number_format((int)$quantity, 0, ',', ' ') }} db</dd></div>
                        @endforeach
                    </dl>
                    <a href="{{ $detailUrl }}{{ $status === 'closed' ? '' : '#return-quality' }}" class="block rounded-md border border-indigo-200 px-3 py-2 text-center text-sm font-semibold text-indigo-600">{{ $status === 'closed' ? 'Megtekintés' : 'Minősítés' }}</a>
                </article>
            @empty
                <p role="status" class="rounded-lg border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">Nincs a szűrésnek megfelelő visszáru.</p>
            @endforelse
        </div>
        <x-listing-footer :rows="$returns" form="quality-filters" select-id="quality-per-page" size-label="Minősítések oldalanként" :sizes="[10, 25, 50, 100]" />
        <p class="text-xs text-gray-500">A munkalista az elkülönítve bevett vevői visszárukat tartalmazza. A hátralévő mennyiség az adott visszáruból még minősítendő áru.</p>
    </div>
</x-movement-layout>
