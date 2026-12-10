@props(['form', 'sorts', 'filters', 'labels' => [], 'columns' => null])
@php
    $columns ??= \App\Support\ListingColumns::forRoute(request()->route()?->getName());
    if (isset($readAccess) && !$readAccess->values()) $sorts = array_diff_key($sorts,array_flip(['price','stock_value','value','issue_value','class','shares']));
    if (isset($readAccess) && !$readAccess->admin() && request()->routeIs('categories.statistics') && !request()->attributes->get('business-read-network')) unset($sorts['aggregate_min_stock']);
    if (isset($readAccess) && !$readAccess->contacts() && request()->routeIs('partners.*')) $sorts = array_diff_key($sorts,array_flip(['email','phone']));
@endphp
<div data-listing-toolbar x-init="configureColumns({{ \Illuminate\Support\Js::from($columns) }})"
    class="grid min-w-0 gap-2 rounded-lg border border-gray-200 bg-white p-2.5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
    <div data-listing-toolbar-search class="min-w-0">{{ $search }}</div>
    <div class="flex min-w-0 flex-wrap items-center gap-2">
        <button type="button" x-cloak data-listing-filter-trigger
            class="inline-flex min-h-11 items-center gap-2 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-indigo-600"
            aria-expanded="false" aria-controls="{{ $form }}-options"
            x-data @click="$dispatch('listing-filter-toggle')">
            <x-icon name="filter" class="h-4 w-4" />
            Szűrők
            @php($filterCount = count(array_filter(\Illuminate\Support\Arr::except($labels, ['search']), fn ($value) => filled($value))))
            @if($filterCount)<span class="rounded bg-indigo-50 px-1.5 text-xs text-indigo-800">{{ $filterCount }}</span>@endif
            {{ $filterBadge ?? '' }}
        </button>
        <x-listing-sort :$sorts :$filters :$form />
    </div>
    <div id="{{ $form }}-options" data-listing-filter-options x-data="listingFilters" x-cloak x-show="open"
        @listing-filter-toggle.window="if ($event.target.closest('form') === $el.closest('form')) toggle()"
        @listing-filters-applied.window="if ($event.detail === $el.closest('form').id) close(false)"
        @keydown.escape.stop.prevent="close()" @pageshow.window="if ($event.persisted) close(false)"
        class="min-w-0 space-y-3 border-t border-gray-200 pt-3 sm:col-span-2">
        <div class="grid min-w-0 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {{ $slot }}
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-primary-button variant="indigo" data-listing-filter-apply class="min-h-11">Szűrés</x-primary-button>
            <button type="button" @click="close()" class="min-h-11 rounded-md px-3 text-sm text-gray-700 hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-indigo-600">Mégse</button>
        </div>
    </div>
</div>
<noscript><style>[data-listing-filter-trigger],[data-listing-filter-options] button[type=button]{display:none!important}[data-listing-filter-options][x-cloak]{display:block!important}</style></noscript>
<x-listing-active-filters :$labels class="mt-3" />
