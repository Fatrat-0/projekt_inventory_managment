@props(['field', 'label', 'sorts', 'filters', 'help' => null])
@php
    $help ??= \App\Support\InventoryHelp::column(request()->route()?->getName(), $attributes->get('data-listing-column', $field));
    $primary = ($filters['sort_by'] ?? null) === $field;
    $secondary = ($filters['then_by'] ?? null) === $field;
    $direction = $primary ? ($filters['sort_dir'] ?? 'asc') : ($filters['then_dir'] ?? 'asc');
    $nextDir = $primary && $direction === 'asc' ? 'desc' : 'asc';
    $parameters = \Illuminate\Support\Arr::except(request()->query(), $secondary ? ['page', 'system_page', 'location_page', 'then_by', 'then_dir'] : ['page', 'system_page', 'location_page']);
    $parameters = array_replace($parameters, ['sort_by' => $field, 'sort_dir' => $nextDir]);
@endphp
<th scope="col" @if($help) aria-label="{{ $label }}" @endif @if($primary) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif {{ $attributes }}>
    @if(isset($sorts[$field]))
        <a href="{{ request()->url().'?'.\Illuminate\Support\Arr::query($parameters) }}" x-data="listingSortLink"
            data-sort-field="{{ $field }}" data-sort-direction="{{ $nextDir }}" @click="submit($event)"
            class="inline-flex min-h-8 items-center gap-1 rounded text-inherit hover:text-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600">
            {{ $label }}
            @if($primary || $secondary)
                <span aria-hidden="true" class="whitespace-nowrap text-indigo-700">{{ $secondary ? '₂' : '' }}{{ $direction === 'asc' ? '↑' : '↓' }}</span>
                @if($secondary)<span class="sr-only">Másodlagos rendezés, {{ $direction === 'asc' ? 'növekvő' : 'csökkenő' }}</span>@endif
            @endif
        </a>
    @else
        {{ $label }}
    @endif
    @if($help)<x-context-help :text="$help" :label="$label.' értelmezése'" />@endif
</th>
