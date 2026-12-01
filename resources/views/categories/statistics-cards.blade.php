<div data-listing-cards data-category-tree-cards>
    @forelse($displayRows as $category)
        @php($ancestors = $category->ancestors ?? [])
        <article data-category-statistic="{{ $category->getKey() }}" @if($filters['mode'] === 'tree') x-show="visible({{ \Illuminate\Support\Js::from($ancestors) }})" @endif class="min-w-0 rounded-lg border border-gray-200 bg-white p-3">
            @include('categories.statistics-entry')
            <dl class="mt-3 grid min-w-0 grid-cols-2 gap-3 border-t border-gray-100 pt-3 text-sm">
                @foreach(\App\Support\ListingColumns::forRoute('categories.statistics') as $column)
                    @continue($column['key'] === 'category_name')
                    @php($field = $column['key'])
                    <div class="min-w-0 [overflow-wrap:anywhere]" data-listing-column="{{ $field }}" x-show="columnVisible('{{ $field }}')"><dt class="mb-1 text-xs text-gray-500">{{ $column['label'] }} @if($column['help'])<x-context-help :text="$column['help']" :label="$column['label'].' értelmezése'" />@endif</dt><dd class="tabular-nums">@include('categories.statistics-cell')</dd></div>
                @endforeach
            </dl>
        </article>
    @empty<p role="status" class="rounded-lg border border-gray-200 bg-white p-6 text-center text-sm">Nincs a szűrésnek megfelelő kategória.</p>@endforelse
</div>
