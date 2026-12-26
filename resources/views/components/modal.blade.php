@props([
    'name',
    'show' => false,
    'maxWidth' => '2xl',
    'native' => false,
    'title' => '',
    'trigger' => '',
    'danger' => false,
    'validateBeforeSubmit' => false,
    'automatic' => false,
    'dismissible' => true,
    'stickyActions' => false,
])

@php
$maxWidth = [
    'sm' => 'sm:max-w-sm',
    'md' => 'sm:max-w-md',
    'lg' => 'sm:max-w-lg',
    'xl' => 'sm:max-w-xl',
    '2xl' => 'sm:max-w-2xl',
][$maxWidth];
@endphp

@if($native)
<div x-data="securityDialog(@js(['show' => (bool) $show, 'validate' => (bool) $validateBeforeSubmit]))" @mfa-mode-changed="errors=[]; fieldErrors={}" data-security-modal>
    @unless($automatic)<button type="button" @click="open()" class="inline-flex min-h-11 items-center justify-center rounded-md border px-4 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600 {{ $danger ? 'border-red-300 text-red-700 hover:bg-red-50' : 'border-gray-300 text-indigo-700 hover:bg-gray-50' }}">{{ $trigger }}</button>@endunless
    <dialog x-ref="dialog" data-security-dialog aria-labelledby="{{ $name }}-title" :aria-busy="saving"
        @cancel.prevent="{{ $dismissible ? 'close()' : '' }}" @close="closed()" @security-dialog-dismiss="{{ $dismissible ? 'if (saving) $event.preventDefault(); else dismiss(false)' : '$event.preventDefault()' }}"
        class="m-auto max-h-[calc(100dvh-2rem)] w-[min(36rem,calc(100vw-1rem))] overflow-y-auto rounded-lg border border-gray-200 bg-white p-3 shadow-xl backdrop:bg-gray-950/40 sm:p-6 [overflow-wrap:anywhere]">
        <h2 id="{{ $name }}-title" class="mb-3 text-lg font-semibold {{ $automatic ? 'sr-only' : '' }}">{{ $title }}</h2>
        <p x-cloak x-show="saving" role="status" class="my-3 text-sm text-gray-600">Biztonsági ellenőrzés folyamatban…</p>
        <div x-ref="feedback" tabindex="-1" role="alert" :data-feedback-type="feedbackType" x-show="errors.length" x-cloak class="my-3 text-sm" :class="feedbackType==='warning' ? 'text-amber-900' : feedbackType==='info' ? 'text-blue-900' : 'text-red-700'">
            <x-icon name="warning" x-show="feedbackType==='warning'" class="mr-1 inline h-4 w-4" /><x-icon name="info" x-show="feedbackType==='info'" class="mr-1 inline h-4 w-4" /><x-icon name="error" x-show="feedbackType==='error'" class="mr-1 inline h-4 w-4" />
            <template x-for="(message,index) in errors" :key="index"><p x-text="message"></p></template>
        </div>
        {{ $slot }}
        @isset($actions)
            <div data-security-actions class="mt-4 flex flex-wrap items-center justify-end gap-3 {{ $stickyActions ? 'sticky bottom-0 z-10 border-t border-gray-100 bg-white py-3' : '' }}">
                @if($dismissible)<x-secondary-button variant="neutral" @click="close()" ::disabled="saving" class="min-h-11 justify-center">Mégse</x-secondary-button>@endif
                {{ $actions }}
            </div>
        @elseif($dismissible)
            <button type="button" @click="close()" :disabled="saving" x-text="issuedCodes.length ? 'Bezárás' : 'Mégse'" class="mt-4 min-h-11 rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold disabled:opacity-50">Mégse</button>
        @endisset
        <a x-cloak x-show="uncertain" href="{{ url()->current() }}" class="ml-3 text-sm text-indigo-700 underline">Állapot ellenőrzése</a>
    </dialog>
</div>
@else

<div
    data-common-modal
    x-data="{
        show: @js($show),
        focusables() {
            // All focusable element types...
            let selector = 'a, button, input:not([type=\'hidden\']), textarea, select, details, [tabindex]:not([tabindex=\'-1\'])'
            return [...$el.querySelectorAll(selector)]
                // All non-disabled elements...
                .filter(el => ! el.hasAttribute('disabled'))
        },
        firstFocusable() { return this.focusables()[0] },
        lastFocusable() { return this.focusables().slice(-1)[0] },
        nextFocusable() { return this.focusables()[this.nextFocusableIndex()] || this.firstFocusable() },
        prevFocusable() { return this.focusables()[this.prevFocusableIndex()] || this.lastFocusable() },
        nextFocusableIndex() { return (this.focusables().indexOf(document.activeElement) + 1) % (this.focusables().length + 1) },
        prevFocusableIndex() { return Math.max(0, this.focusables().indexOf(document.activeElement)) -1 },
    }"
    x-init="$watch('show', value => {
        if (value) {
            document.body.classList.add('overflow-y-hidden');
            {{ $attributes->has('focusable') ? 'setTimeout(() => firstFocusable().focus(), 100)' : '' }}
        } else {
            document.body.classList.remove('overflow-y-hidden');
        }
    })"
    x-on:open-modal.window="$event.detail == '{{ $name }}' ? show = true : null"
    x-on:close-modal.window="$event.detail == '{{ $name }}' ? show = false : null"
    x-on:close.stop="show = false"
    x-on:keydown.escape.window="show = false"
    x-on:keydown.tab.prevent="$event.shiftKey || nextFocusable().focus()"
    x-on:keydown.shift.tab.prevent="prevFocusable().focus()"
    x-show="show"
    class="fixed inset-0 overflow-y-auto px-4 py-6 sm:px-0 z-50"
    style="display: {{ $show ? 'block' : 'none' }};"
>
    <div
        x-show="show"
        class="fixed inset-0 transform transition-all"
        x-on:click="show = false"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
    >
        <div class="absolute inset-0 bg-gray-500 opacity-75"></div>
    </div>

    <div
        x-show="show"
        class="mb-6 bg-white rounded-lg overflow-hidden shadow-xl transform transition-all sm:w-full {{ $maxWidth }} sm:mx-auto"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
    >
        {{ $slot }}
    </div>
</div>
@endif
