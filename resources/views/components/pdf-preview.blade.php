@props(['id', 'url', 'title', 'buttonLabel' => '', 'options', 'checkboxes', 'description' => '', 'contextLabel' => '', 'forceWhen' => [], 'disabledWhen' => [], 'inline' => false, 'selects' => [], 'visibleWhen' => [], 'contentBlocks' => [], 'quantitySummaryLabel'=>'Fizikai és kitárolható készlet'])
@php
    $panel = $inline ? 'section' : 'dialog';
    if (isset($readAccess) && !$readAccess->values()) { unset($checkboxes['show_prices'], $checkboxes['show_value']); $options['show_prices'] = false; $options['show_value'] = false; unset($selects['distribution_metric']['values']['stock_value']); if(isset($checkboxes['show_summary'])) $checkboxes['show_summary']=$quantitySummaryLabel; }
@endphp
<div {{ $attributes->class(['sm:ml-auto' => !$inline]) }} data-pdf-preview x-data="pdfPreview({{ Illuminate\Support\Js::from(['url' => $url, 'options' => $options, 'forceWhen' => $forceWhen, 'inline' => $inline, 'contentBlocks'=>$contentBlocks]) }})" @statistics-distribution-changed.window="distributionChanged($event.detail)" @product-flow-changed.window="if(!options.partner_report) flowChanged($event.detail)" @partner-flow-changed.window="if(options.partner_report) flowChanged($event.detail)">
    @unless($inline)
        <button type="button" x-ref="trigger" @click="show()" class="inline-flex min-h-11 items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium hover:bg-gray-50"><x-icon name="document" class="h-4 w-4" />{{ $buttonLabel }}</button>
    @endunless
    <{{ $panel }} aria-labelledby="{{ $id }}-title"
        @if($inline)
            class="overflow-hidden rounded-lg border border-gray-200 bg-white"
            style="height: max(30rem, calc(100dvh - var(--app-topbar-height, 4rem) - 7rem));"
        @else
            x-ref="dialog" @close="closed()" aria-modal="true" class="rounded-lg border-0 p-0 shadow-2xl backdrop:bg-gray-900/60"
            style="width: calc(100% - 1rem); max-width: none; height: calc(100dvh - 1rem); max-height: none;"
        @endif>
        <div class="flex h-full flex-col">
            <header class="grid shrink-0 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-2 border-b border-gray-200 bg-white px-3 py-2">
                <button type="button" data-pdf-settings-toggle x-ref="settingsToggle" @click="toggleSettings()" :aria-expanded="settingsOpen" aria-controls="{{ $id }}-settings" :aria-label="settingsOpen ? 'Beállítások elrejtése' : 'PDF testreszabása'" :title="settingsOpen ? 'Beállítások elrejtése' : 'PDF testreszabása'" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600"><span class="inline-flex" :class="!settingsOpen && 'rotate-180'" aria-hidden="true"><x-icon name="sidebar-close" class="h-5 w-5" /></span></button>
                <h3 id="{{ $id }}-title" class="min-w-0 flex-1 truncate text-sm font-semibold text-gray-900">{{ $title }}@if($contextLabel !== '')<span class="font-normal"> · {{ $contextLabel }}</span>@endif</h3>
                <div class="col-span-3 flex flex-wrap items-center justify-end gap-2 sm:col-span-1">
                <a role="link" :tabindex="hasContent ? 0 : -1" :href="hasContent ? previewUrl : null" :aria-disabled="!hasContent" @click="if (!hasContent) $event.preventDefault()" href="{{ $url.(str_contains($url, '?') ? '&' : '?').'preview=1' }}" target="_blank" rel="noopener" aria-label="Előnézet külön lapon" title="Előnézet külön lapon – akkor is használható, ha a böngésző nem támogatja a beágyazott PDF-et" class="rounded-md px-2 py-1.5 text-sm text-indigo-600 hover:bg-indigo-50">Külön lapon</a>
                <a role="link" :tabindex="hasContent ? 0 : -1" :href="hasContent ? downloadUrl : null" :aria-disabled="!hasContent" @click="if (!hasContent) $event.preventDefault()" :class="!hasContent && 'opacity-50'" href="{{ $url }}" aria-label="PDF letöltése" class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-700">Letöltés</a>
                @unless($inline)<button type="button" @click="$refs.dialog.close()" aria-label="Előnézet bezárása" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md text-xl text-gray-500 hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-indigo-600">×</button>@endunless
                </div>
            </header>
            <div class="flex min-h-0 flex-1 flex-col md:flex-row">
                <aside id="{{ $id }}-settings" x-show.immediate="settingsOpen" aria-labelledby="{{ $id }}-settings-title" class="flex max-h-[38vh] shrink-0 flex-col overflow-hidden border-b border-gray-200 bg-gray-50 md:max-h-none md:w-72 md:border-b-0 md:border-r">
                    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-gray-200 px-4 py-1">
                        <h4 id="{{ $id }}-settings-title" class="text-sm font-semibold text-gray-800">PDF testreszabása</h4>
                    </div>
                        <div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-4">
                            @if(array_key_exists('document_title', $options))<label class="block text-sm text-gray-700">Dokumentum címe<input type="text" x-model="options.document_title" @input.debounce.400ms="updateOptions()" maxlength="120" placeholder="Alapértelmezett dokumentumcím" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm"></label>@endif
                            <div><p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Lap tájolása</p><div class="grid grid-cols-2 gap-2">
                                <button type="button" @click="options.orientation = 'portrait'; updateOptions()" :aria-pressed="options.orientation === 'portrait'" :class="options.orientation === 'portrait' ? 'bg-indigo-600 text-white' : 'border border-gray-300 bg-white text-gray-700'" class="rounded-md px-2 py-2 text-sm font-medium">Álló (A4)</button>
                                <button type="button" @click="options.orientation = 'landscape'; updateOptions()" :aria-pressed="options.orientation === 'landscape'" :class="options.orientation === 'landscape' ? 'bg-indigo-600 text-white' : 'border border-gray-300 bg-white text-gray-700'" class="rounded-md px-2 py-2 text-sm font-medium">Fekvő (A4)</button>
                            </div></div>
                            <fieldset @change="updateOptions()" class="space-y-3"><legend class="mb-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Megjelenő elemek</legend>
                                @foreach($checkboxes as $key => $label)
                                <div @if(isset($visibleWhen[$key])) x-show="options.{{ $visibleWhen[$key] }}" class="ml-6" @endif>
                                    <label class="flex items-start gap-2 text-sm text-gray-700"><input type="checkbox" x-model="options.{{ $key }}" @if(isset($forceWhen[$key]) || isset($disabledWhen[$key])) :disabled="options.{{ $forceWhen[$key] ?? $disabledWhen[$key] }}" @endif class="mt-0.5 rounded border-gray-300 text-indigo-600"><span>{{ $label }}</span></label>
                                    @foreach($selects as $selectKey=>$select)
                                        @if(($select['when'] ?? null) === $key)<div x-show="options.{{ $key }}" class="ml-6 mt-3"><label for="{{ $id }}-{{ $selectKey }}" class="block text-xs text-gray-700">{{ $select['label'] }}</label><select id="{{ $id }}-{{ $selectKey }}" x-model="options.{{ $selectKey }}" @change="updateOptions()" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm">@foreach($select['values'] as $value=>$selectLabel)<option value="{{ $value }}">{{ $selectLabel }}</option>@endforeach</select></div>@endif
                                    @endforeach
                                </div>
                                @endforeach
                            </fieldset>
                            @foreach($selects as $key=>$select)
                                @unless(isset($select['when']))<div><label for="{{ $id }}-{{ $key }}" class="block text-sm text-gray-700">{{ $select['label'] }}</label><select id="{{ $id }}-{{ $key }}" x-model="options.{{ $key }}" @change="updateOptions()" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm">@foreach($select['values'] as $value=>$selectLabel)<option value="{{ $value }}">{{ $selectLabel }}</option>@endforeach</select></div>@endunless
                            @endforeach
                            <p x-cloak x-show="!hasContent" role="alert" class="text-sm font-medium text-amber-900">Legalább egy tartalmi blokkot kapcsolj be.</p>
                            <button type="button" @click="resetOptions()" class="text-xs font-medium text-indigo-600 underline">Alapbeállítások visszaállítása</button>
                            @if($description !== '')<p class="text-xs leading-relaxed text-gray-500">{{ $description }}</p>@endif
                            {{ $slot }}
                        </div>
                </aside>
            <div class="flex min-h-0 min-w-0 flex-1 flex-col bg-gray-100">
                <p x-cloak x-show="!hasContent" class="p-4 text-sm text-gray-700">Válaszd ki, mely tartalmi blokkok szerepeljenek a dokumentumban.</p>
                <p x-cloak x-show="loading" role="status" class="shrink-0 px-3 py-2 text-sm text-gray-700">PDF-előnézet betöltése…</p>
                <div x-cloak x-show="error" role="alert" class="shrink-0 space-y-2 bg-amber-50 p-3 text-sm text-amber-900"><p x-text="error"></p><button type="button" @click="loadPreview()" class="rounded border border-amber-700 px-3 py-2 font-semibold">Újrapróbálás</button></div>
                <template x-if="open && frameUrl">
                    <iframe x-ref="frame" :src="frameUrl" x-init="$el.dataset.previewRequest = frameRevision" @load="loaded($event)" x-on:error="failed($event)" :aria-busy="loading" title="{{ $title }}" class="min-h-0 w-full flex-1 border-0 bg-white"></iframe>
                </template>
            </div>
            </div>
        </div>
    </{{ $panel }}>
</div>
