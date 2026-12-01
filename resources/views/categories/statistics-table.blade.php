<div data-listing-table data-category-tree-table class="min-w-0 overflow-x-auto rounded-lg border border-gray-200 bg-white">
    <table class="w-full table-fixed text-left text-sm text-gray-700"><caption class="sr-only">Kategóriák teljes részfájának készlete, globális minimumjelzéssel</caption>
        <thead class="bg-gray-50 text-xs text-gray-600"><tr>
            <x-listing-sort-heading field="category_name" label="Kategória" :sorts="\App\Queries\CategoryStatisticsListing::SORTS" :$filters class="w-[30%] px-3 py-3" />
            @foreach(\App\Support\ListingColumns::forRoute('categories.statistics') as $column)
                @continue($column['key'] === 'category_name')
                @php($field = $column['key'])
                @if($field === 'stock')<x-listing-group-sort-heading :fields="['available','physical']" label="Készlet" :sorts="\App\Queries\CategoryStatisticsListing::SORTS" :$filters data-listing-column="stock" x-show="columnVisible('stock')" class="px-2 py-3 text-right" />
                @else<x-listing-sort-heading :$field :label="$column['label']" :sorts="\App\Queries\CategoryStatisticsListing::SORTS" :$filters data-listing-column="{{ $field }}" x-show="columnVisible('{{ $field }}')" class="break-words px-2 py-3 {{ $field === 'status' ? '' : 'text-right' }}" />@endif
            @endforeach
            <x-listing-column-heading />
        </tr></thead><tbody class="divide-y divide-gray-100">
        @forelse($displayRows as $category)
            @php($ancestors = $category->ancestors ?? [])
            <tr data-category-statistic="{{ $category->getKey() }}" data-category-context="{{ (int)($category->is_context ?? false) }}" @if($filters['mode'] === 'tree') x-show="visible({{ \Illuminate\Support\Js::from($ancestors) }})" @endif class="align-top hover:bg-gray-50">
                <td data-listing-column="category_name" class="px-3 py-3">@include('categories.statistics-entry')</td>
                @foreach(\App\Support\ListingColumns::forRoute('categories.statistics') as $column)
                    @continue($column['key'] === 'category_name')
                    @php($field = $column['key'])
                    <td data-listing-column="{{ $field }}" x-show="columnVisible('{{ $field }}')" class="px-2 py-3 tabular-nums [overflow-wrap:anywhere] {{ $field === 'status' ? '' : 'text-right' }}">@include('categories.statistics-cell')</td>
                @endforeach
                <td x-cloak></td>
            </tr>
        @empty<tr><td colspan="8" role="status" class="px-4 py-10 text-center text-gray-600">Nincs a szűrésnek megfelelő kategória.</td></tr>@endforelse
        </tbody>
    </table>
</div>
