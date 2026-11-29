@props(['cancelUrl', 'label' => 'Módosítások mentése'])
<div class="flex min-w-0 flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
    <p x-cloak x-show="dirty && !submitting" data-unsaved-changes class="text-sm font-medium text-amber-900">Mentetlen módosítások</p>
    <div class="ml-auto flex flex-wrap items-center gap-3">
        <a href="{{ $cancelUrl }}" class="inline-flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-gray-600 hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-indigo-500">Mégse</a>
        <x-primary-button variant="indigo" x-bind:disabled="submitting" x-bind:aria-busy="submitting" class="min-h-11 min-w-36">
            <span x-show="!submitting">{{ $label }}</span><span x-cloak x-show="submitting">Mentés…</span>
        </x-primary-button>
    </div>
</div>
