@props(['menuId', 'label'])
<div x-data="rowActions" class="flex shrink-0 justify-end" @resize.window="if (open) position()" @scroll.window.capture="if (open) position()">
    <button type="button" x-ref="trigger" popovertarget="{{ $menuId }}" aria-controls="{{ $menuId }}" aria-haspopup="menu"
        :aria-expanded="open" aria-label="Műveletek: {{ $label }}" title="Műveletek"
        @keydown.arrow-down.prevent="keyboardOpen()" @keydown.arrow-up.prevent="keyboardOpen(true)"
        class="inline-flex h-11 w-11 items-center justify-center rounded-md text-xl font-semibold text-gray-500 hover:bg-indigo-50 hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500"><span aria-hidden="true">⋮</span></button>
    <div id="{{ $menuId }}" x-ref="menu" popover="auto" role="menu" aria-label="{{ $label }} műveletei"
        @toggle="changed($event)" @keydown="navigate($event)" @focusout="leave($event)"
        class="app-action-menu fixed m-0 max-h-[calc(100dvh-1rem)] w-60 max-w-[calc(100vw-1rem)] overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 text-left text-sm text-gray-700 shadow-xl" style="inset: auto;">
        {{ $slot }}
    </div>
</div>
