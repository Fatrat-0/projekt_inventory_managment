@props(['record', 'column'])
@php
    $group = $column['fields'];
    $fields = $group ?? [$column['key'] => ''];
@endphp
@foreach($fields as $key => $label)
    @php
        $value = $record['values'][$key] ?? null;
        $url = $record['links'][$key] ?? null;
        $badge = $column['badge'] || isset($record['badges'][$key]) || $key === 'status';
        $prominent = in_array($key, ['product_name', 'remaining_quantity', 'pending_putaway_quantity'], true);
        $muted = in_array($key, ['sku', 'origin'], true);
    @endphp
    @if($group)
        <div data-listing-field="{{ $key }}" @class(['mt-0.5' => !$loop->first, 'font-semibold text-gray-900' => $prominent, 'text-gray-600' => $muted])>
            @if($label)<span class="font-normal text-gray-600">{{ $label }}:</span>@endif
    @endif
    @if($url && filled($value))
        <a href="{{ $url }}" class="rounded font-semibold text-indigo-700 hover:underline focus-visible:ring-2 focus-visible:ring-indigo-600">{{ $value }}</a>
    @elseif($badge && filled($value))
        <span class="inline-block rounded-md px-2 py-0.5 text-xs font-semibold {{ $record['badges'][$key] ?? 'bg-gray-100 text-gray-800' }}">{{ $value }}</span>
    @else
        {{ filled($value) ? $value : '—' }}
    @endif
    @if($group)</div>@endif
@endforeach
@foreach($record['alerts'][$column['key']] ?? [] as $alert)
    <div data-listing-alert class="mt-1 rounded-md px-2 py-1 text-xs {{ $alert['tone'] === 'danger' ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-900' }}">
        <strong class="flex items-center gap-1"><x-icon name="warning" class="h-3.5 w-3.5" />{{ $alert['label'] }}</strong><span>{{ $alert['detail'] }}</span>
    </div>
@endforeach
@if(!empty($record['notes'][$column['key']]))
    <ul class="mt-1 space-y-1 text-xs text-gray-700">
        @foreach($record['notes'][$column['key']] as $note)
            <li>{{ $note }}</li>
        @endforeach
    </ul>
@endif
