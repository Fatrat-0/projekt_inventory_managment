@props(['sorts', 'filters', 'form', 'selectId' => null])
@if($selectId)
    <div data-listing-card-sort class="w-full flex-wrap items-end gap-2">
        <div class="min-w-0 flex-1">
            <label for="{{ $selectId }}" class="mb-1 block text-xs text-gray-600">Rendezés</label>
            <select id="{{ $selectId }}" onchange="this.form.elements.namedItem('sort_by').value=this.value; this.form.requestSubmit()"
                class="min-h-10 w-full rounded-md border-gray-300 text-sm">
                @foreach($sorts as $key => $label)<option value="{{ $key }}" @selected($filters['sort_by'] === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="{{ $selectId }}-direction" class="mb-1 block text-xs text-gray-600">Irány</label>
            <select id="{{ $selectId }}-direction" onchange="this.form.elements.namedItem('sort_dir').value=this.value; this.form.requestSubmit()"
                class="min-h-10 max-w-full rounded-md border-gray-300 text-sm">
                <option value="asc" @selected($filters['sort_dir'] === 'asc')>Növekvő</option>
                <option value="desc" @selected($filters['sort_dir'] === 'desc')>Csökkenő</option>
            </select>
        </div>
    </div>
@else
<details data-listing-card-sort="block"
    {{ $attributes->class('rounded-lg border border-gray-200 bg-white p-3 text-sm') }}>
    <summary class="cursor-pointer font-medium text-gray-700">Rendezés: {{ $sorts[$filters['sort_by']] }} {{ $filters['sort_dir'] === 'asc' ? '↑' : '↓' }}</summary>
    <div class="mt-2 flex flex-wrap gap-2">
        @foreach($sorts as $key => $label)
            @php($direction = $filters['sort_by'] === $key && $filters['sort_dir'] === 'asc' ? 'desc' : 'asc')
            <a href="{{ request()->fullUrlWithQuery(['page' => null, 'sort_by' => $key, 'sort_dir' => $direction]) }}" @if($filters['sort_by'] === $key) aria-current="true" @endif
               @click="if (!$event.ctrlKey && !$event.metaKey && !$event.shiftKey && !$event.altKey) { $event.preventDefault(); const form = document.getElementById('{{ $form }}'); form.elements.namedItem('sort_by').value = '{{ $key }}'; form.elements.namedItem('sort_dir').value = '{{ $direction }}'; form.requestSubmit(); }"
               class="rounded-md border px-2 py-2 {{ $filters['sort_by'] === $key ? 'border-indigo-200 bg-indigo-50 text-indigo-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $label }} {{ $filters['sort_by'] === $key ? ($filters['sort_dir'] === 'asc' ? '↑' : '↓') : '↕' }}</a>
        @endforeach
    </div>
</details>
@endif
