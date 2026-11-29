@props(['value', 'required' => false])

@if($required)<div class="flex items-baseline gap-1">@endif
<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-gray-700']) }}>
    {{ $value ?? $slot }}
</label>
@if($required)<span aria-hidden="true" class="text-red-700">*</span></div>@endif
