@props(['rows', 'form', 'selectId', 'sizes' => [15, 25, 50, 100], 'sizeLabel' => 'Találatok oldalanként'])
@php
    $sizes = array_values(array_unique([(int) $rows->perPage(), ...$sizes]));
    sort($sizes);
@endphp
<div {{ $attributes->class('flex min-w-0 flex-wrap items-center justify-between gap-3 text-sm text-gray-600') }}>
    <div class="flex min-w-0 flex-wrap items-center gap-3">
        <span class="tabular-nums" aria-live="polite">{{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} / {{ $rows->total() }} találat</span>
        <label for="{{ $selectId }}" class="sr-only">{{ $sizeLabel }}</label>
        <select id="{{ $selectId }}" name="per_page" form="{{ $form }}" onchange="this.form.requestSubmit()"
            class="min-h-10 rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            @foreach($sizes as $size)<option value="{{ $size }}" @selected($rows->perPage() === $size)>{{ $size }} / oldal</option>@endforeach
        </select>
        <noscript><button type="submit" form="{{ $form }}" class="rounded-md border border-gray-300 px-3 py-2">Oldalméret alkalmazása</button></noscript>
    </div>
    {{ $rows->onEachSide(1)->links('pagination.inventory') }}
</div>
