<x-category-layout :context="$context">
    <div class="app-page space-y-4 py-4" data-standard-list data-listing-page="categories" x-data="listingView('categories')" :data-listing-view="viewMode" @resize.window.debounce.100ms="updateDefaultView(); closeMenus(true)">
        <x-listing-heading title="Kategóriák" :rows="$categories">
            @if($readAccess?->values() ?? true)<a href="{{ route('categories.create', ['context' => $context]) }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500">+ Új kategória</a>@endif
        </x-listing-heading>
        <x-operation-feedback />
        <form id="category-filters" method="GET" action="{{ route('categories.index') }}">
            <input type="hidden" name="category_id" value="{{ $filters['category_id'] }}">
            <x-listing-toolbar form="category-filters" :sorts="\App\Queries\CategoryListing::sorts()" :$filters :labels="['search' => $filters['search'], 'category_id' => $selectedCategory?->category_name, 'type' => ['root' => 'Főkategóriák', 'child' => 'Alkategóriák'][$filters['type']] ?? null]">
                <x-slot:search><label for="category-search" class="mb-1 block text-xs font-medium text-gray-600">Kategóriák keresése</label>
                <x-listing-search :endpoint="route('categories.index')" :query="$filters['search']" id="category-search" label="Kategóriák keresése" placeholder="Név vagy közvetlen szülő…" filter-name="category_id" :clear-filter-on-edit="true" results-label="Kategóriajavaslatok" input-class="min-h-11" /></x-slot:search>
                <div><label for="category-type" class="mb-1 block text-xs font-medium text-gray-600">Kategória típusa</label><select id="category-type" name="type" class="min-h-10 rounded-md border-gray-300 text-sm"><option value="">Összes kategória</option><option value="root" @selected($filters['type'] === 'root')>Főkategóriák</option><option value="child" @selected($filters['type'] === 'child')>Alkategóriák</option></select></div>
            </x-listing-toolbar>
        </form>

        <div data-listing-table class="min-w-0 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="w-full text-left text-sm text-gray-600"><caption class="sr-only">{{ ($readAccess?->values() ?? true) ? 'Kategóriák és készletfigyelési minimumok' : 'Kategóriák és hierarchia' }}</caption>
                <thead class="border-b border-gray-200 bg-gray-50 text-xs"><tr>
                    <x-listing-sort-heading field="category_name" label="Kategória" :sorts="\App\Queries\CategoryListing::sorts()" :$filters data-listing-column="category_name" class="px-4 py-3" />
                    <x-listing-group-sort-heading :fields="['products_count','children_count']" label="Termékek és alkategóriák" :sorts="\App\Queries\CategoryListing::sorts()" :$filters data-listing-column="counts" x-show="columnVisible('counts')" class="px-4 py-3 text-right" />
@if($readAccess?->values() ?? true)                    <x-listing-group-sort-heading :fields="['default_item_min_stock','aggregate_min_stock']" label="Minimumok" :sorts="\App\Queries\CategoryListing::sorts()" :$filters data-listing-column="minimums" x-show="columnVisible('minimums')" class="px-4 py-3 text-right" />@endif
                    <x-listing-column-heading actions />
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                @forelse($categories as $category)
                    <tr data-category-id="{{ $category->category_id }}" class="align-top hover:bg-gray-50">
                        <td data-listing-column="category_name" class="max-w-sm px-4 py-3 [overflow-wrap:anywhere]">@include('categories.master-name')</td>
                        <td data-listing-column="counts" x-show="columnVisible('counts')" class="px-4 py-3 text-right">@include('categories.master-fields')</td>
@if($readAccess?->values() ?? true)                        <td data-listing-column="minimums" x-show="columnVisible('minimums')" class="px-4 py-3 text-right">@include('categories.master-minimums')</td>@endif
                        <td data-listing-column="actions" class="px-1 py-2">@include('categories.actions', ['variant' => 'table'])</td>
                    </tr>
                @empty<tr><td colspan="4" :colspan="visibleColumnCount()" role="status" class="px-4 py-12 text-center">Nincs a feltételeknek megfelelő kategória.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        <div data-listing-cards>
            @forelse($categories as $category)
                <article data-category-id="{{ $category->category_id }}" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4">
                    <div class="flex items-start justify-between gap-2"><div class="min-w-0">@include('categories.master-name')</div>@include('categories.actions', ['variant' => 'card'])</div>
                    <div class="mt-3 grid min-w-0 gap-3 sm:grid-cols-2">
                        <div data-listing-column="counts" x-show="columnVisible('counts')">@include('categories.master-fields')</div>
@if($readAccess?->values() ?? true)                        <div data-listing-column="minimums" x-show="columnVisible('minimums')">@include('categories.master-minimums')</div>@endif
                    </div>
                </article>
            @empty<p role="status" class="p-6 text-center text-sm text-gray-500">Nincs a feltételeknek megfelelő kategória.</p>@endforelse
        </div>
        <x-listing-footer :rows="$categories" form="category-filters" select-id="category-per-page" />
@if($readAccess?->values() ?? true)        <p class="text-xs text-gray-500">A kategóriaminimum a teljes részfa globális kitárolható készletére vonatkozik. A termékenkénti alapminimum a közvetlen kategóriához tartozik; a kapcsolatszámok közvetlen termékeket és alkategóriákat számlálnak. A „Termékek az ágban” művelet az összes leszármazott kategória termékeit is megnyitja. Üres minimum: nincs beállítva; 0: beállított nulla.</p>@endif
    </div>
</x-category-layout>
