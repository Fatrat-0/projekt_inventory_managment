@props(['records', 'sorts', 'filters', 'columns', 'label', 'tableOnly' => false, 'showColumnControl' => true])
<div data-listing-table data-listing-scroll role="region" aria-label="{{ $label }} táblázata" tabindex="0"
    class="w-full overflow-x-auto rounded-lg border border-gray-200 bg-white [contain:inline-size_layout_paint]">
    <table class="w-full text-left text-sm text-gray-700">
        <caption class="sr-only">{{ $label }}</caption>
        <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold text-gray-700">
            <tr>
                @foreach($columns as $column)
                    <x-listing-sort-heading :field="$column['key']" :label="$column['label']" :$sorts :$filters
                        data-listing-column="{{ $column['key'] }}" x-show="columnVisible($el.dataset.listingColumn)"
                        :class="$column['numeric'] ? 'px-3 py-2 text-right' : 'px-3 py-2'" />
                @endforeach
                @if($showColumnControl)<x-listing-column-heading :$columns />@endif
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($records as $record)
                <tr {{ new \Illuminate\View\ComponentAttributeBag($record['attributes'] ?? []) }} data-listing-record="{{ $record['id'] }}" class="hover:bg-gray-50">
                    @foreach($columns as $column)
                        <td data-listing-column="{{ $column['key'] }}" x-show="columnVisible($el.dataset.listingColumn)"
                            @class(['max-w-64 px-3 py-2.5 align-top', 'min-w-28' => $column['fields'], 'text-right tabular-nums' => $column['numeric']])>
                            <x-listing-record-value :$record :$column />
                        </td>
                    @endforeach
                    @if($showColumnControl)<td x-cloak></td>@endif
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}"
                    :colspan="visibleColumnCount() + {{ (int) $showColumnControl }}">{{ $empty ?? '' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@unless($tableOnly)
<div data-listing-cards>
    @php($recordLabel = $columns[0]['fields'] ? array_key_first($columns[0]['fields']) : $columns[0]['key'])
    @forelse($records as $record)
        <article {{ new \Illuminate\View\ComponentAttributeBag($record['attributes'] ?? []) }} data-listing-record="{{ $record['id'] }}"
            aria-label="{{ $record['values'][$recordLabel] }}" class="rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-700">
            <header class="flex min-w-0 flex-wrap items-start justify-between gap-2 border-b border-gray-100 pb-2">
                <div class="min-w-0 font-semibold text-gray-900"><x-listing-record-value :$record :column="$columns[0]" /></div>
                @foreach($columns as $column)
                    @if($column['badge'])
                        <div data-listing-column="{{ $column['key'] }}" x-show="columnVisible($el.dataset.listingColumn)"><x-listing-record-value :$record :$column /></div>
                    @endif
                @endforeach
            </header>
            <dl class="mt-3 grid min-w-0 grid-cols-2 gap-3">
                @foreach(array_slice($columns, 1) as $column)
                    @continue($column['badge'])
                    <div data-listing-column="{{ $column['key'] }}" x-show="columnVisible($el.dataset.listingColumn)" class="min-w-0">
                        <dt class="text-xs text-gray-600">{{ $column['label'] }}</dt>
                        <dd @class(['font-medium', 'tabular-nums' => $column['numeric']])><x-listing-record-value :$record :$column /></dd>
                    </div>
                @endforeach
            </dl>
        </article>
    @empty
        <div class="col-span-full">{{ $empty ?? '' }}</div>
    @endforelse
</div>
@endunless
