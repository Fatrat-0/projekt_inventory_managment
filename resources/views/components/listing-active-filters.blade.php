@props(['labels', 'clearLabel' => 'Szűrők törlése'])
@php
    $labels = array_filter($labels, fn ($label) => $label !== null && $label !== '');
@endphp
@if($labels)
    <div {{ $attributes->class('flex min-w-0 flex-wrap items-center gap-2') }} aria-label="Aktív szűrők">
        @foreach($labels as $key => $item)
            @php
                $label = is_array($item) ? $item['label'] : $item;
                $name = is_array($item) ? $item['remove'] : $label.' szűrő eltávolítása';
            @endphp
            <a href="{{ request()->fullUrlWithoutQuery([$key, 'page', 'system_page', 'location_page']) }}" aria-label="{{ $name }}"
                class="inline-flex min-h-9 max-w-full items-center gap-2 rounded-md border border-indigo-100 bg-indigo-50 px-2.5 text-xs text-indigo-800 hover:bg-indigo-100 focus-visible:ring-2 focus-visible:ring-indigo-500">
                <span class="min-w-0 [overflow-wrap:anywhere]">{{ $label }}</span><span aria-hidden="true">×</span>
            </a>
        @endforeach
        <a href="{{ request()->fullUrlWithoutQuery([...array_keys($labels), 'page', 'system_page', 'location_page']) }}" class="inline-flex min-h-9 items-center px-1 text-sm text-gray-600 underline focus-visible:ring-2 focus-visible:ring-indigo-500">{{ $clearLabel }}</a>
    </div>
@endif
