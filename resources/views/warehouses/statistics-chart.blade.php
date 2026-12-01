@php($presentation = \App\Support\StatisticsPresentation::chart($chartData, $key))
<section aria-labelledby="warehouse-statistics-{{ $key }}" class="min-w-0 self-start rounded-lg border border-gray-200 bg-white p-4" data-statistics-chart data-chart-state="{{ $presentation['state'] }}">
    <header class="min-w-0"><h2 id="warehouse-statistics-{{ $key }}" class="inline font-semibold text-gray-900">{{ $title }}</h2><x-context-help :concept="$key === 'stock' ? 'physical' : ($key === 'weight' ? 'weight' : 'pallets')" :label="$title.' értelmezése'" /><p class="mt-1 text-xs text-gray-600">{{ $subtitle }}</p></header>
    @if($presentation['draw'])
        <div class="relative mx-auto my-4 aspect-square w-52 max-w-full sm:w-56" data-statistics-ring>
            @include('warehouses.statistics-ring')
            <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center gap-1 px-9 text-center"><strong class="max-w-full break-words text-xl font-semibold tabular-nums text-gray-900">{{ $presentation['value'] }}</strong><span class="max-w-full text-xs text-gray-600">{{ $valueLabel }}</span></div>
        </div>
    @else
        <div class="my-4 rounded-md p-3 text-center {{ $presentation['state'] === 'overloaded' ? 'bg-red-50 text-red-800' : ($presentation['state'] === 'empty' ? 'bg-gray-50 text-gray-700' : 'bg-amber-50 text-amber-900') }}" role="status" data-statistics-chart-warning><strong class="block break-words text-lg tabular-nums">{{ $presentation['value'] }}</strong><p class="mt-1 text-sm">{{ $presentation['note'] }}</p></div>
    @endif
    @if($parts)
        <dl class="space-y-2 text-sm text-gray-700" data-statistics-legend>
            @foreach($parts as $i => $amount)
                @php($concept = $key === 'stock' ? (['Tárhelyen'=>'assigned','Szabadon álló, nem elkülönített'=>'loose','Elkülönítve'=>'quarantined','Összekészítve'=>'staged','Betárolásra vár'=>'pending'][$legend[$i]] ?? null) : ['used_capacity','reserved_capacity','free_capacity'][$i])
                <div class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-3 gap-y-1" data-statistics-legend-row>
                    <dt class="flex min-w-0 items-start gap-1"><span aria-hidden="true" class="mt-2 h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $colors[$i] }}" data-statistics-swatch></span><span class="min-w-0 break-words">{{ $legend[$i] }}</span><x-context-help :$concept :label="$legend[$i].' értelmezése'" /></dt>
                    <dd class="min-w-0 text-right tabular-nums"><strong class="block break-words font-semibold text-gray-900" data-statistics-amount>{{ \App\Support\WarehouseStatisticsReport::format($amount, $unit) }}</strong><span data-statistics-percentage class="block text-xs text-gray-500">{{ $presentation['state'] === 'unknown' ? 'Nem állapítható meg' : \App\Support\StatisticsPresentation::percentage($amount, $presentation['denominator']) }}</span></dd>
                </div>
            @endforeach
            @if($key !== 'stock')<div class="flex flex-wrap justify-between gap-2 border-t border-gray-100 pt-2"><dt>Megadott kapacitás</dt><dd class="font-semibold tabular-nums">{{ $presentation['state'] === 'unknown' ? 'Nem állapítható meg' : \App\Support\WarehouseStatisticsReport::format($presentation['denominator'], $unit) }}</dd></div>@endif
        </dl>
    @endif
</section>
