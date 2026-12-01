@php($minimum = $category->aggregate_min_stock)
@php($available = $category->global_metrics['available'])
<div data-minimum-progress="{{ $category->getKey() }}" class="min-w-0 text-xs">
    @if($minimum !== null && $minimum > 0 && $available !== null)
        @php($percent = 100 * $available / $minimum)
        <div class="mb-1 flex flex-wrap justify-between gap-2 text-gray-600"><span>Globálisan kitárolható: {{ \App\Support\StockQuantity::format($available) }}</span><span>Minimum: {{ \App\Support\StockQuantity::format($minimum) }} · {{ \App\Support\StatisticsPresentation::percentage($available, $minimum) }}</span></div>
        <div aria-hidden="true" class="h-2 overflow-hidden rounded bg-gray-100"><div class="h-full rounded {{ $category->stock_status === 'low' ? 'bg-red-600' : 'bg-emerald-600' }}" style="width: {{ min(100, max(0, $percent)) }}%"></div></div>
        <p class="mt-1 {{ $category->stock_status === 'low' ? 'text-red-700' : 'text-emerald-800' }}">{{ $category->stock_status === 'low' ? 'Minimum alatt · Hiány: '.\App\Support\StockQuantity::format($category->shortage) : 'Minimumot eléri' }}</p>
    @elseif($available === null)<p class="text-amber-900">Nem állapítható meg</p>
    @elseif($minimum === null)<p class="text-gray-500">Nincs beállítva kategóriaág-minimum.</p>
    @else<p class="text-gray-600">Beállított nulla minimum · nincs pozitív küszöb.</p>@endif
</div>
