<x-movement-layout>
    <div data-standard-list data-listing-page="movements" x-data="listingView('movements')" :data-listing-view="viewMode"
        @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)" class="app-page space-y-4 py-4">
        <x-listing-heading title="Készletmozgások" :rows="$movements">
            <a href="{{ $createUrl }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">+ Új mozgás</a>
            @include('movements.pdf-options')
        </x-listing-heading>
        @if(($filters['partner_analysis']??null)==='1')<p role="status" class="rounded-lg border border-indigo-100 bg-indigo-50 p-3 text-xs text-indigo-900">Partnerstatisztikai hatókör: csak jogosult raktárak külső és visszárumozgásai, Budapest szerinti időszakkal. A partnerkapcsolatot a visszáru eredeti mozgása is igazolhatja.</p><input type="hidden" form="movement-filters" name="partner_analysis" value="1">@if(!empty($filters['category_id']))<input type="hidden" form="movement-filters" name="category_id" value="{{ $filters['category_id'] }}">@endif @endif
        <x-operation-feedback />
            <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-gray-600">
                <span>A szűrt találatok összesen:</span>
                <span>Bevételezés <strong class="text-green-700">+{{ number_format($totalIn, 0, ',', ' ') }} db</strong></span>
                <span>Kiadás <strong class="text-red-700">−{{ number_format($totalOut, 0, ',', ' ') }} db</strong></span>
            </div>
        <form id="movement-filters" method="get" action="{{ route('movements.index') }}">
            <x-listing-toolbar form="movement-filters" :sorts="$sortOptions" :$filters :labels="$filterLabels">
                <x-slot:search><x-listing-search :endpoint="route('movements.index')" :query="$filters['search']" id="movement-search"
                        label="Mozgások keresése" placeholder="Termék, cikkszám vagy bizonylatszám…" input-class="min-h-11" filter-name="product_id" results-label="Kereső termékjavaslatai"
                        empty-hint="Nincs egyező termékjavaslat. A megadott szövegre továbbra is kereshetsz."
                        more-hint="Az első 8 termék látható. Pontosítsd a keresést a további találatokhoz." /></x-slot:search>
                    <div class="sm:col-span-2 xl:col-span-3"><x-listing-date-presets :presets="$datePresets" /></div>
                    @foreach(['type' => 'Mozgás típusa', 'product_id' => 'Termék', 'warehouse_id' => 'Raktár', 'user_id' => 'Rögzítette'] as $key => $label)
                        <div>
                            <label for="movement-{{ $key }}" class="block text-xs font-medium text-gray-600 mb-1">{{ $label }}</label>
                            @if($key === 'product_id')
                                <x-product-picker :products="$products" id="movement-product_id" :value="$filters['product_id'] ?? ''" form="movement-filters" />
                            @else
                            <select id="movement-{{ $key }}" name="{{ $key }}" form="movement-filters" class="w-full rounded-md border-gray-300 text-sm">
                                <option value="">Összes</option>
                                @if($key === 'type')
                                    <option value="in" @selected($filters[$key] === 'in')>Bevételezés</option>
                                    <option value="out" @selected($filters[$key] === 'out')>Kiadás</option>
                                @else
                                    @php
                                        $choices = match($key) { 'product_id' => $products, 'warehouse_id' => $warehouses, default => $users };
                                    @endphp
                                    @foreach($choices as $choice)
                                        <option value="{{ $choice->getKey() }}" @selected((string)$filters[$key] === (string)$choice->getKey())>{{ $choice->product_name ?? $choice->warehouse_name ?? $choice->name }}{{ $key === 'product_id' ? ' ('.$choice->sku.')' : '' }}</option>
                                    @endforeach
                                @endif
                            </select>
                            @endif
                        </div>
                    @endforeach
                    <div>
                        <label for="movement-kind" class="block text-xs font-medium text-gray-600 mb-1">Művelet jellege</label>
                        <select id="movement-kind" name="kind" form="movement-filters" class="w-full rounded-md border-gray-300 text-sm">
                            <option value="">Összes művelet</option>
                            @foreach(\App\Queries\MovementListing::KINDS as $value => $label)
                                <option value="{{ $value }}" @selected($filters['kind'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="movement-origin" class="mb-1 block text-xs font-medium text-gray-600">Mozgás eredete</label>
                        <select id="movement-origin" name="origin" form="movement-filters" class="w-full rounded-md border-gray-300 text-sm">
                            <option value="">Minden eredet</option>
                            @foreach(\App\Models\InventoryMovement::ORIGIN_LABELS as $value => $label)
                                <option value="{{ $value }}" @selected($filters['origin'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="movement-partner-filter" class="block text-xs font-medium text-gray-600 mb-1">Partner</label>
                        @php($partnerItems = $partners->map(fn ($partner) => ['value' => (string)$partner->id, 'label' => $partner->name.' · #'.$partner->id.($partner->isArchived() ? ' · Archivált' : '')])->values())
                        <x-autocomplete-picker :items="$partnerItems" id="movement-partner-filter" name="partner_id" :value="$filters['partner_id'] ?? ''" form="movement-filters"
                            placeholder="Partner neve…" clear-label="Partner törlése a mezőből" results-label="Partnertalálatok" />
                    </div>
                    <div><label for="movement-date-from" class="block text-xs font-medium text-gray-600 mb-1">Dátumtól</label><input id="movement-date-from" x-ref="dateFrom" type="date" name="date_from" form="movement-filters" value="{{ $filters['date_from'] }}" class="w-full rounded-md border-gray-300 text-sm"></div>
                    <div><label for="movement-date-to" class="block text-xs font-medium text-gray-600 mb-1">Dátumig (beleértve)</label><input id="movement-date-to" x-ref="dateTo" type="date" name="date_to" form="movement-filters" value="{{ $filters['date_to'] }}" class="w-full rounded-md border-gray-300 text-sm"></div>
            </x-listing-toolbar>
        </form>
        <div class="space-y-4">
            <div data-listing-table class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-sm text-left text-gray-600">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-600 border-b">
                        <tr>
                            @foreach($sortOptions as $key => $label)
                                <x-listing-sort-heading :field="$key" :$label :sorts="$sortOptions" :$filters data-listing-column="{{ $key }}" x-show="columnVisible('{{ $key }}')" class="px-3 py-2 {{ $key === 'quantity' ? 'text-right' : '' }}" />
                            @endforeach
                            <th data-listing-column="reference" x-show="columnVisible('reference')" scope="col" class="px-4 py-3">Hivatkozás</th>
                            <x-listing-column-heading />

                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($movements as $movement)
                            <tr data-movement-id="{{ $movement->id }}" class="hover:bg-indigo-50/30">
                                <td data-listing-column="created_at" x-show="columnVisible('created_at')" class="px-4 py-3 whitespace-nowrap">{{ \App\Support\BusinessTime::format($movement->created_at) }}</td>
                                <td data-listing-column="type" x-show="columnVisible('type')" class="px-4 py-3">@include('movements.origin')</td>
                                <td data-listing-column="product_name" x-show="columnVisible('product_name')" class="px-4 py-3 min-w-[180px]"><a href="{{ route('movements.show', ['movement' => $movement, 'context' => $listContext]) }}" class="block font-semibold text-gray-900 hover:text-indigo-600 hover:underline">{{ $movement->product->product_name }}</a>
                                    <a href="{{ route('movements.show', ['movement' => $movement, 'context' => $listContext]) }}" class="text-xs font-mono text-indigo-600 hover:underline">{{ $movement->movement_number }}</a><div class="text-xs font-mono text-gray-500">{{ $movement->product->sku }}</div></td>
                                <td data-listing-column="warehouse_name" x-show="columnVisible('warehouse_name')" class="px-4 py-3">{{ $movement->warehouse->warehouse_name }}</td>
                                <td data-listing-column="quantity" x-show="columnVisible('quantity')" class="px-4 py-3 text-right whitespace-nowrap font-medium">{{ $movement->type === 'in' ? '+' : '−' }}{{ number_format($movement->quantity, 0, ',', ' ') }} db</td>
                                <td data-listing-column="user_name" x-show="columnVisible('user_name')" class="px-4 py-3">{{ $movement->user->name }}</td>
                                <td data-listing-column="reference" x-show="columnVisible('reference')" class="px-4 py-3 break-words max-w-xs">@include('movements.list-reference')</td>
                                <td x-cloak></td>

                            </tr>
                        @empty
                            <tr><td colspan="7" :colspan="visibleColumnCount() + 1">
                                <div class="px-4 py-12 text-center text-sm text-gray-600" role="status">Nincs a feltételeknek megfelelő készletmozgás. @if($filterLabels)<a href="{{ route('movements.index') }}" class="block mt-2 text-indigo-600 underline">Szűrők törlése</a>@endif</div>
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('movements.cards')
            <x-listing-footer :rows="$movements" form="movement-filters" select-id="movement-per-page" :sizes="[10, 25, 50, 100]" />
        </div>
    </div>
</x-movement-layout>
