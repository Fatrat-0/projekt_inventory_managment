@props(['state', 'label' => null])
@php($label ??= \App\Support\RoleReference::STATES[$state])
<span data-permission-mark="{{ $state }}" title="{{ $label }}" class="relative inline-flex shrink-0 items-center {{ $state === 'allowed' ? 'text-green-700' : ($state === 'conditional' ? 'text-amber-800' : 'text-gray-500') }}">
    <x-icon :name="$state === 'allowed' ? 'check-circle' : ($state === 'conditional' ? 'info' : 'close')" class="h-5 w-5" />
    <span class="sr-only">{{ $label }}</span>
</span>
