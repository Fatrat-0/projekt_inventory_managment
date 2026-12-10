<x-partner-layout :$context>
    <div class="app-page space-y-4 py-4" data-standard-list data-listing-page="partners" x-data="listingView('partners')" :data-listing-view="viewMode" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)">
        <x-listing-heading title="Partnerek" :rows="$partners">
            @can('manage-master-data')<a href="{{ route('partners.create', ['context' => $context, 'type' => $filters['type']]) }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500">+ Új partner</a>@endcan
        </x-listing-heading>
        <x-operation-feedback />
        @cannot('manage-master-data')<p class="text-xs text-gray-600">Hiányzó termék, csomagolás vagy partner létrehozásához és módosításához raktárvezetői jogosultság szükséges.</p>@endcannot
        <form id="partner-filters" method="GET" action="{{ route('partners.index') }}">
            <input type="hidden" name="partner_id" value="{{ $filters['partner_id'] }}">
            <x-listing-toolbar form="partner-filters" :sorts="\App\Queries\PartnerListing::SORTS" :$filters :labels="['search' => $filters['search'], 'partner_id' => $selectedPartner ? ['label' => $selectedPartner->name.' · #'.$selectedPartner->id, 'remove' => 'Pontos partnerszűrés törlése'] : null, 'type' => \App\Models\Partner::TYPES[$filters['type']] ?? null, 'contact' => \App\Queries\PartnerListing::CONTACTS[$filters['contact']] ?? null, 'status' => $filters['status'] === 'active' ? null : \App\Queries\PartnerListing::STATUSES[$filters['status']]]">
                <x-slot:search><label for="partner-search" class="mb-1 block text-xs font-medium text-gray-600">Partnerek keresése</label>
                <x-listing-search :endpoint="route('partners.index')" :query="$filters['search']" id="partner-search" label="Partnerek keresése" :placeholder="($readAccess?->contacts() ?? true) ? 'Név, kapcsolattartó, e-mail, telefon vagy település…' : 'Partner neve…'" filter-name="partner_id" :clear-filter-on-edit="true" results-label="Partnerjavaslatok" input-class="min-h-11" /></x-slot:search>
                <div class="min-w-0 max-w-full"><label for="partner-filter-type" class="mb-1 block text-xs font-medium text-gray-600">Partner típusa</label><select id="partner-filter-type" name="type" class="min-h-10 max-min-h-10 w-full rounded-md border-gray-300 text-sm"><option value="">Összes partner</option>@foreach(\App\Models\Partner::TYPES as $value => $label)<option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $label }}</option>@endforeach</select><p class="mt-1 text-xs text-gray-500">Vevő vagy beszállító választásakor a kettős típus is szerepel. A Statisztika kizárólagos típuscsoportokat használ.</p></div>
            @if($readAccess?->contacts() ?? true)<div class="min-w-0 max-w-full"><label for="partner-contact" class="mb-1 block text-xs font-medium text-gray-600">Elérhetőség</label><select id="partner-contact" name="contact" class="min-h-10 max-min-h-10 w-full rounded-md border-gray-300 text-sm"><option value="">Összes elérhetőség</option>@foreach(\App\Queries\PartnerListing::CONTACTS as $value => $label)<option value="{{ $value }}" @selected($filters['contact'] === $value)>{{ $label }}</option>@endforeach</select></div>@endif
            <div class="min-w-0 max-w-full"><label for="partner-status" class="mb-1 block text-xs font-medium text-gray-600">Állapot</label><select id="partner-status" name="status" class="min-h-10 max-min-h-10 w-full rounded-md border-gray-300 text-sm">@foreach(\App\Queries\PartnerListing::STATUSES as $value => $label)<option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>@endforeach</select></div>
            </x-listing-toolbar>
        </form>

        <div data-listing-table class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="w-full text-left text-sm text-gray-600">
                <caption class="sr-only">Vevők és beszállítók elérhetőségei</caption>
                <thead class="border-b border-gray-200 bg-gray-50 text-xs"><tr>
                    @foreach((($readAccess?->contacts() ?? true)?\App\Queries\PartnerListing::SORTS:array_diff_key(\App\Queries\PartnerListing::SORTS,array_flip(['email','phone']))) as $key => $label)
                        @php($active = $filters['sort_by'] === $key)
                        @php($direction = $active && $filters['sort_dir'] === 'asc' ? 'desc' : 'asc')
                        <x-listing-sort-heading :field="$key" :$label :sorts="\App\Queries\PartnerListing::SORTS" :$filters data-listing-column="{{ $key }}" x-show="columnVisible('{{ $key }}')" class="px-3 py-2" />
                    @endforeach
                    <x-listing-column-heading actions />
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($partners as $partner)
                        <tr data-partner-id="{{ $partner->id }}" class="align-top hover:bg-gray-50">
                            <td data-listing-column="name" x-show="columnVisible('name')" class="max-w-sm [overflow-wrap:anywhere] px-4 py-4">@can('manage-master-data')<a href="{{ route('partners.edit', ['partner' => $partner, 'context' => $context]) }}" class="font-semibold text-gray-900 hover:text-indigo-600">{{ $partner->name }}</a>@else<span class="font-semibold text-gray-900">{{ $partner->name }}</span>@endcan<p class="mt-1 text-xs text-gray-400">#{{ $partner->id }} @if($partner->isArchived())<span class="ml-1 rounded bg-gray-200 px-1.5 py-0.5 text-gray-700">Archivált</span>@endif</p></td>
                            <td data-listing-column="type" x-show="columnVisible('type')" class="px-4 py-4"><span class="whitespace-nowrap rounded-md bg-gray-100 px-2 py-1 text-xs text-gray-700">{{ \App\Models\Partner::TYPES[$partner->type] ?? 'Ismeretlen típus' }}</span></td>
                            @if($readAccess?->contacts() ?? true)
<td data-listing-column="email" x-show="columnVisible('email')" class="max-w-xs px-4 py-4">@include('partners.contact', ['field' => 'email'])</td>
@endif

                            @if($readAccess?->contacts() ?? true)
<td data-listing-column="phone" x-show="columnVisible('phone')" class="max-w-xs px-4 py-4">@include('partners.contact', ['field' => 'phone'])</td>
@endif

                            <td data-listing-column="actions" x-show="columnVisible('actions')" class="px-1 py-2">@include('partners.actions', ['variant' => 'table'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" :colspan="visibleColumnCount()" role="status" class="px-4 py-12 text-center">Nincs a feltételeknek megfelelő partner.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div data-listing-cards>
            @forelse($partners as $partner)
                <article data-partner-id="{{ $partner->id }}" class="rounded-lg border border-gray-200 bg-white p-4">
                    <div class="flex items-start justify-between gap-3"><div class="min-w-0"><h3 class="break-words font-semibold text-gray-900">@can('manage-master-data')<a href="{{ route('partners.edit', ['partner' => $partner, 'context' => $context]) }}">{{ $partner->name }}</a>@else<span class="font-semibold text-gray-900">{{ $partner->name }}</span>@endcan</h3><p class="mt-1 text-xs text-gray-500"><span data-listing-column="type" x-show="columnVisible('type')">{{ \App\Models\Partner::TYPES[$partner->type] ??  'Ismeretlen típus' }}</span> · #{{ $partner->id }} @if($partner->isArchived()) · Archivált @endif</p></div>@include('partners.actions', ['variant' => 'card'])</div>
                    <dl class="mt-3 space-y-3 text-sm">@if($readAccess?->contacts() ?? true)
<div data-listing-column="email" x-show="columnVisible('email')"><dt class="text-xs text-gray-500">E-mail</dt><dd class="mt-1">@include('partners.contact', ['field' => 'email'])</dd></div>
@endif
@if($readAccess?->contacts() ?? true)
<div data-listing-column="phone" x-show="columnVisible('phone')"><dt class="text-xs text-gray-500">Telefon</dt><dd class="mt-1">@include('partners.contact', ['field' => 'phone'])</dd></div>
@endif
</dl>
                </article>
            @empty
                <p role="status" class="rounded-lg border border-gray-200 bg-white p-6 text-center text-sm text-gray-500">Nincs a feltételeknek megfelelő partner.</p>
            @endforelse
        </div>
        <x-listing-footer :rows="$partners" form="partner-filters" select-id="partner-per-page" />
    </div>
</x-partner-layout>
