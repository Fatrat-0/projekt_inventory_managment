@props(['remaining', 'total' => 10])
@php($level = $remaining === 0 ? 'empty' : ($remaining <= 3 ? 'low' : 'normal'))
<div role="meter" aria-label="Megmaradt helyreállítási kódok" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $remaining }}" aria-valuetext="{{ $remaining }} megmaradt helyreállítási kód a {{ $total }}-ből." data-code-stock>
    <div aria-hidden="true" class="flex items-baseline gap-2"><p class="text-4xl font-semibold {{ $level === 'empty' ? 'text-red-700' : ($level === 'low' ? 'text-amber-800' : 'text-gray-900') }}" data-remaining-codes>{{ $remaining }}</p><span class="text-lg text-gray-500">/ {{ $total }}</span></div>
    <div aria-hidden="true" class="profile-code-segments" data-level="{{ $level }}">
        @for($segment=0;$segment<$total;$segment++)<span data-filled="{{ $segment < $remaining ? 'true' : 'false' }}"></span>@endfor
    </div>
    <p class="mt-2 text-xs text-gray-500">Megmaradt helyreállítási kódok</p>
</div>
