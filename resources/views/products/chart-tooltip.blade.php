<div x-ref="tooltip" x-show="activeDay" x-cloak role="status" data-analysis-tooltip :style="{left:left+'px',top:top+'px'}" class="pointer-events-none absolute z-30 w-64 max-w-[calc(100vw-1rem)] rounded-lg border border-gray-200 bg-white p-3 text-xs text-gray-900 shadow-lg">
    <p class="break-words font-semibold" x-text="activeDay?.label"></p>
    @if($flow)
        @foreach(($series??\App\Queries\ProductAnalytics::FLOW_LABELS) as $key=>$label)<p x-show="enabled.includes('{{ $key }}')"><span>{{ $label }}: </span><strong x-text="format(activeDay?.flows?.{{ $key }})+' db'"></strong></p>@endforeach
    @else
        <p x-text="activeDay?.detail"></p><p x-text="activeDay?.value"></p>
    @endif
</div>
