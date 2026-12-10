@props(['text' => null, 'concept' => null, 'label' => 'A mező értelmezése', 'id' => null])
@php($text ??= $concept ? \App\Support\InventoryHelp::text($concept) : null)
@php($id ??= 'context-help-'.\Illuminate\Support\Str::uuid())
@if($text)
<span x-cloak x-data="contextHelp" data-context-help class="inline-flex shrink-0 align-middle font-normal normal-case text-gray-500" @pointermove="hover($event)" @pointerleave="later()">
    <button type="button" x-ref="trigger" data-context-help-trigger aria-label="{{ $label }}" aria-controls="{{ $id }}" :aria-expanded="opened" :aria-describedby="opened ? @js($id) : null" @click.stop.prevent="toggle()" @focus="show()" @blur="later()" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-gray-500 hover:bg-indigo-50 hover:text-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600"><svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" class="h-4 w-4"><circle cx="10" cy="10" r="7.5"/><path d="M10 9v5m0-8v1" stroke-width="1.5"/></svg></button>
    <span id="{{ $id }}" x-ref="tip" popover="manual" role="tooltip" data-context-help-panel @toggle="changed($event)" @pointerenter="clearTimeout(timer)" @pointerleave="later()" class="overflow-y-auto overscroll-contain rounded-lg border border-gray-200 bg-white p-3 text-left text-sm font-normal normal-case leading-relaxed text-gray-700 shadow-xl [overflow-wrap:anywhere]" style="position:fixed;inset:auto;margin:0;width:min(22rem,calc(100vw - 1rem));max-height:calc(100dvh - 1rem);">{{ $text }}</span>
</span>
@endif
