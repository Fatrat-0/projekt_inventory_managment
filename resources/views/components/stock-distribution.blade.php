@props(['categoryBars' => [], 'warehouseBars' => [], 'warehouseId' => null, 'categoryId' => null, 'routeName' => 'categories.statistics', 'issue' => false, 'value' => '0.00', 'id' => 'category-distribution', 'context' => '', 'metrics' => ['available'=>'Kitárolható készlet','physical'=>'Fizikai készlet','stock_value'=>'Fizikai készletérték'], 'initialMetric'=>'available', 'initialGroup'=>null, 'showControls'=>true, 'extraFilters'=>[], 'showValue'=>true])
@php
    if (isset($readAccess) && !$readAccess->values()) { unset($metrics['stock_value']); $showValue = false; }
    if (request()->attributes->get('business-read-network')) $extraFilters['scope'] = 'network';
@endphp
<section data-stock-distribution aria-label="Készletmegoszlás" x-data="{ metric: '{{ $initialMetric }}', group: '{{ $initialGroup ?? ($categoryBars ? 'category' : 'warehouse') }}' }" @change="$dispatch('statistics-distribution-changed', { metric, group })" class="flex min-w-0 flex-col self-start rounded-lg border border-gray-200 bg-white p-4">
    <header class="flex min-w-0 flex-wrap items-start justify-between gap-2"><div class="min-w-0"><h2 class="inline font-semibold text-gray-900">Készletmegoszlás</h2> @foreach($metrics as $helpConcept => $helpLabel)<span x-show="metric === '{{ $helpConcept }}'" @if($helpConcept !== $initialMetric) x-cloak @endif><x-context-help :concept="$helpConcept" :label="$helpLabel.' értelmezése'" /></span>@endforeach<p class="mt-1 text-xs text-gray-600" data-distribution-title>@if(!$showControls){{ $metrics[$initialMetric] }} {{ $initialGroup==='warehouse'?'raktáranként':'kategóriánként' }} · @endif Egymást át nem fedő csoportok.@if($showValue) Fizikai érték, aktuális egységárakon: <strong data-distribution-value>{{ $value === null ? 'Nem állapítható meg' : \App\Support\StockValue::format($value).' Ft' }}</strong>@endif</p></div></header>
    {{ $controls ?? '' }}
    @if($showControls)<div class="my-3 grid min-w-0 gap-2 sm:grid-cols-2">
        <label for="{{ $id }}-metric" class="min-w-0 text-xs text-gray-600">Mutató<select id="{{ $id }}-metric" data-distribution-metric x-model="metric" class="mt-1 min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm">@foreach($metrics as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        @if($categoryBars)<label for="{{ $id }}-group" class="min-w-0 text-xs text-gray-600">Csoportosítás<select id="{{ $id }}-group" data-distribution-group x-model="group" class="mt-1 min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm"><option value="category">{{ $categoryId ? 'Közvetlen termékek és alkategóriák' : 'Főkategóriák' }}</option><option value="warehouse">{{ $warehouseId ? 'Kiválasztott raktár' : 'Raktárak' }}</option></select></label>@endif
    </div>
    @endif
    <p class="my-2 text-xs text-gray-500">Közös skála: a legnagyobb ismert csoport értéke 100%, nem a teljes készletből vett arány.</p>
    @if($issue)<p role="status" class="rounded bg-amber-50 p-3 text-sm text-amber-900">A hibás kategóriahierarchia miatt a kategóriaeloszlás nem állapítható meg.</p>@endif
    @foreach(['category' => $categoryBars, 'warehouse' => $warehouseBars] as $group => $items)
        <div data-distribution-group-panel="{{ $group }}" x-show="group === '{{ $group }}'" @if(($initialGroup ?? ($categoryBars ? 'category' : 'warehouse')) !== $group) x-cloak @endif class="min-w-0">
            @if($items)
                <p class="mb-2 text-xs text-gray-500">{{ count($items) }} csoport{{ count($items) > 8 ? ' · A teljes lista görgethető.' : '.' }}</p>
                <ul class="max-h-96 space-y-4 overflow-y-auto overscroll-contain pr-1">
                    @foreach($items as $item)
                        <li data-distribution-item="{{ $item['id'] ?? 'direct' }}" class="min-w-0">
                            <div class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-3 gap-y-1 text-sm">
                                @if($item['id'] !== null)
                                    <a data-distribution-drill href="{{ route($routeName, array_filter(array_replace($extraFilters, ['category_id' => $group === 'category' ? $item['id'] : $categoryId, 'warehouse_id' => $group === 'warehouse' ? $item['id'] : $warehouseId, 'context' => $context]))) }}" title="{{ $item['hint'] }}" class="min-w-0 break-words font-medium text-indigo-700 underline decoration-indigo-200 underline-offset-2 hover:decoration-indigo-700">{{ $item['name'] }}</a>
                                @else<span class="min-w-0 break-words font-medium text-gray-800">{{ $item['name'] }}</span>@endif
                                @foreach(array_keys($metrics) as $metric)<span data-distribution-number="{{ $metric }}" x-show="metric === '{{ $metric }}'" @if($metric !== $initialMetric) x-cloak @endif class="min-w-0 max-w-48 break-words text-right font-semibold tabular-nums">{{ $item['display'][$metric] }}</span>@endforeach
                            </div>
                            @foreach(array_keys($metrics) as $metric)
                                <div x-show="metric === '{{ $metric }}'" @if($metric !== $initialMetric) x-cloak @endif class="mt-1">
                                    @if($item['known'][$metric] && !($group === 'category' && $issue))<div aria-hidden="true" class="h-2 overflow-hidden rounded bg-gray-100"><div data-distribution-bar="{{ $metric }}" class="h-full rounded bg-indigo-600" style="width: {{ $item['width'][$metric] }}%"></div></div>@endif
                                </div>
                            @endforeach
                        </li>
                    @endforeach
                </ul>
                @foreach(array_keys($metrics) as $metric)
                    @if(collect($items)->every(fn ($item) => $item['metrics'][$metric] !== null && \Brick\Math\BigDecimal::of($item['metrics'][$metric])->isZero()))<p data-distribution-empty="{{ $metric }}" x-show="metric === '{{ $metric }}'" @if($metric !== $initialMetric) x-cloak @endif class="mt-3 text-sm text-gray-600">A kiválasztott bontásban minden érték nulla.</p>@endif
                    @if(!$items[0]['known'][$metric])<p x-show="metric === '{{ $metric }}'" @if($metric !== $initialMetric) x-cloak @endif role="status" class="mt-3 text-xs text-amber-900">A teljes eloszlás nem állapítható meg. Az ismert részértékeket külön, sávok nélkül mutatjuk.</p>@endif
                @endforeach
            @else<p class="py-6 text-sm text-gray-600">Nincs megjeleníthető készletmegoszlás.</p>@endif
        </div>
    @endforeach
</section>
