@props(['columns' => null, 'id' => 'listing-columns', 'cards' => false])
@php($columns ??= \App\Support\ListingColumns::forRoute(request()->route()?->getName()))
@php($title = $cards ? 'Kártyák mezői' : 'Táblázat oszlopai')
@if($columns)
    <div x-cloak data-listing-columns-control class="shrink-0">
        <div x-data="listingColumns" class="flex justify-end" @resize.window="if (open) position()" @scroll.window.capture="if (open && !$refs.menu.contains($event.target)) position()">
            <button type="button" x-ref="trigger" popovertarget="{{ $id }}-panel" aria-controls="{{ $id }}-panel" aria-haspopup="dialog" :aria-expanded="open" aria-label="{{ $cards ? 'Mezők' : $title }}" title="{{ $title }}" @class(['inline-flex items-center justify-center gap-2 rounded-md text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500', 'h-11 border border-gray-300 bg-white px-3 text-sm font-medium' => $cards, 'h-10 w-10' => !$cards])><x-icon name="column-settings" class="h-4 w-4" />@if($cards)<span>Mezők</span>@endif</button>
            <div id="{{ $id }}-panel" x-ref="menu" data-listing-columns-panel popover="auto" role="dialog" tabindex="-1" aria-labelledby="{{ $id }}-title" @beforetoggle="preparing($event)" @toggle="changed($event)" @focusout="leave($event)" @change="refreshPosition()" class="app-action-menu flex max-h-[calc(100dvh-1rem)] flex-col overflow-hidden rounded-lg border border-gray-200 bg-white p-3 text-left text-sm font-normal normal-case text-gray-700 shadow-xl" style="position: fixed; inset: auto; width: min(20rem, calc(100vw - 1rem));">
                <h2 id="{{ $id }}-title" class="mb-2 shrink-0 font-semibold text-gray-900">{{ $title }}</h2>
                <div x-ref="options" data-listing-column-options class="min-h-0 space-y-1 overflow-y-auto overscroll-contain">
                    @foreach($columns as $column)
                        <div class="flex min-h-10 items-start gap-1 rounded-md px-2 py-1 hover:bg-gray-50">
                        <label class="flex min-w-0 flex-1 items-start gap-2 py-1 {{ $column['required'] ? 'text-gray-400' : 'cursor-pointer' }}">
                            <input type="checkbox" data-column-key="{{ $column['key'] }}" aria-label="{{ $column['label'] }} oszlop megjelenítése" @checked($column['defaultVisible']) :checked="columnVisible('{{ $column['key'] }}')" @change="setColumn('{{ $column['key'] }}', $event.target.checked)" @disabled($column['required']) class="mt-0.5 rounded border-gray-300 text-indigo-600 disabled:opacity-60">
                            <span class="min-w-0 break-words">{{ $column['label'] }}@if($column['required'])<span class="block text-xs font-normal">Mindig látható</span>@endif</span>
                        </label>
                        @if(!empty($column['help']))<x-context-help :text="$column['help']" :label="$column['label'].' értelmezése'" />@endif
                        </div>
                    @endforeach
                    <p class="mt-3 border-t border-gray-100 pt-3 text-xs text-gray-500">A mezők láthatósága a táblázatra és a kártyákra is vonatkozik. A rendezés változatlan marad.</p>
                    @if(collect($columns)->contains('standaloneFields',true))<p class="mt-2 text-xs text-gray-500">Az összesített és az egyedi mezők ugyanazokat az adatokat mutatják; bekapcsoláskor egymást váltják.</p>@endif
                </div>
                <button type="button" @click="resetColumns(); refreshPosition()" class="mt-3 min-h-10 w-full shrink-0 rounded-md border border-gray-300 px-3 py-2 text-sm font-medium hover:bg-gray-50">Alapbeállítások visszaállítása</button>
            </div>
        </div>
    </div>
@endif
