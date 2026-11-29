@props(['presets'])
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="Gyors dátumszűrők"><span class="text-xs font-medium text-gray-600">Időszak:</span>
    @foreach($presets as $preset)
        <a href="{{ $preset['url'] }}" x-data data-date-from="{{ $preset['from'] }}" data-date-to="{{ $preset['to'] }}"
            @click="if (!$event.ctrlKey && !$event.metaKey && !$event.shiftKey && !$event.altKey) {
                const form = $el.closest('form');
                if (form) {
                    $event.preventDefault();
                    form.elements.date_from.value = $el.dataset.dateFrom;
                    form.elements.date_to.value = $el.dataset.dateTo;
                    form.requestSubmit(form.querySelector('[data-listing-filter-apply]'));
                }
            }"
            @if($preset['active']) aria-current="true" @endif class="rounded-md border px-3 py-1.5 text-xs font-medium {{ $preset['active'] ? 'border-indigo-200 bg-indigo-50 text-indigo-800' : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' }}">{{ $preset['label'] }}</a>
    @endforeach
</div>
