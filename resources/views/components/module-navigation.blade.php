@props(['label'])
@php
    $menuId = 'module-navigation-'.\Illuminate\Support\Str::random(10);
    $currentLabel = 'Nézetek';
    preg_match_all('/<a\b[^>]*>/u', (string)$slot, $navigationLinks);
    foreach ($navigationLinks[0] as $link) {
        if (str_contains($link, 'aria-current="page"') && preg_match('/aria-label="([^"]*)"/u', $link, $name)) {
            $currentLabel = html_entity_decode($name[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            break;
        }
    }
@endphp
<nav {{ $attributes->merge(['aria-label'=>$label])->class(['module-navigation']) }} data-module-navigation x-data="moduleNavigation"
     @pageshow.window="restore($event)" @resize.window="schedule()" @scroll.window.capture="position()">
    <details x-ref="fallback" data-module-fallback class="module-navigation-fallback">
        <summary class="module-navigation-button"><span>{{ $currentLabel }}</span><x-icon name="chevron-down" class="h-4 w-4 shrink-0" /></summary>
        <div x-ref="source" class="module-navigation-fallback-links">{{ $slot }}</div>
    </details>
    <div x-ref="primary" data-module-primary></div>
    <button type="button" x-ref="trigger" data-module-more popovertarget="{{ $menuId }}" aria-controls="{{ $menuId }}" aria-haspopup="dialog"
            @click.prevent="toggle()" @keydown.arrow-down.prevent="if (!open) toggle()" @keydown.escape.prevent.stop="close(true)"
            :aria-expanded="open" :aria-label="moreLabel" :title="moreLabel" class="module-navigation-button" hidden
            :class="activeInMore && 'bg-indigo-50 text-indigo-700'">
        <span x-text="moreText">Továbbiak</span><x-icon name="chevron-down" class="h-4 w-4 shrink-0" />
    </button>
    <div id="{{ $menuId }}" x-ref="menu" data-module-menu popover="auto" role="dialog" aria-label="További modulnézetek"
         @beforetoggle="preparing($event)" @toggle="changed($event)" @keydown.escape.prevent.stop="close(true)"
         @focusout="leave($event)" @click="if ($event.target.closest('a')) close(false)"></div>
    <div x-ref="measure" data-module-measure aria-hidden="true" inert></div>
</nav>
