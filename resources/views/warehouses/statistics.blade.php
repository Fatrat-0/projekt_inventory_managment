<x-warehouse-layout :$context>
    @php($selected = $options->firstWhere('warehouse_id', $warehouseId))
    <div class="app-page space-y-4 py-4" data-warehouse-statistics>
        <x-page-toolbar title="Raktári statisztika" :description="$selected?->warehouse_name ?? 'Összes raktár'">
            @if(($readAccess?->values() ?? false) && !$readAccess->hasLocal())<a href="{{ route('warehouses.create') }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-600 px-3 text-sm font-semibold text-white">Új raktár</a>@endif
            @if($selected)
                <a href="{{ route('warehouses.show', ['warehouse' => $selected] + ($context !== '' ? ['context' => $context] : [])) }}" data-statistics-controls class="inline-flex min-h-11 items-center rounded-md px-3 text-sm font-medium text-indigo-700 hover:bg-indigo-50">Raktár adatlapja</a>
            @endif
            @if($hasStatistics)
                <x-pdf-preview id="warehouse-statistics-pdf" data-statistics-controls
                    :url="route('warehouses.statistics-pdf', ['scope'=>$scopeMode]+($warehouseId !== null ? ['warehouse_id' => $warehouseId] : []))"
                    title="Raktári statisztika PDF-előnézete" button-label="Statisztika PDF"
                    :options="\App\Support\WarehouseStatisticsPdfOptions::defaults()"
                    :checkboxes="\App\Support\WarehouseStatisticsPdfOptions::SECTIONS" :content-blocks="\App\Support\WarehouseStatisticsPdfOptions::contentBlocks()"
                    :selects="['distribution_metric'=>['when'=>'show_distribution','label'=>'Készletmegoszlás mutatója','values'=>['available'=>'Kitárolható készlet','physical'=>'Fizikai készlet','stock_value'=>'Fizikai készletérték']]]"
                    :description="'A PDF a kiválasztott nézet adatait tartalmazza. Raktár: '.($selected?->warehouse_name ?? 'Összes raktár').'.'" />
            @endif
        </x-page-toolbar>
        <x-operation-feedback />
        @include('components.read-scope-switch', ['scopeLabel'=>$scopeLabel,'scopeMode'=>$scopeMode])
        @if($options->isNotEmpty())
            <form method="GET" action="{{ route('warehouses.statistics') }}" data-statistics-controls class="grid min-w-0 gap-2 rounded-lg border border-gray-200 bg-white p-3 sm:grid-cols-2">
                <input type="hidden" name="scope" value="{{ $scopeMode }}">@if($context !== '')<input type="hidden" name="context" value="{{ $context }}">@endif
                <label class="min-w-0 text-xs font-medium text-gray-600">Raktár
                    <select name="warehouse_id" onchange="if(this.name==='warehouse_id' && this.form.elements.namedItem('scope')) this.form.elements.namedItem('scope').value='local'; this.form.requestSubmit()" class="mt-1 block min-h-11 w-full max-w-full rounded-md border-gray-300 text-sm">
                        <option value="">Összes raktár</option>
                        @foreach($options as $option)
                            <option value="{{ $option->warehouse_id }}" @selected($option->warehouse_id === $warehouseId)>{{ $option->warehouse_name }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button type="submit" class="min-h-10 rounded-md bg-indigo-600 px-3 text-sm font-semibold text-white hover:bg-indigo-700">Megjelenítés</button></noscript>
            </form>
        @endif

        @if(!$hasStatistics)
            <p class="rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-600">Jelenleg nincs megjeleníthető raktár.</p>
        @else
            <dl class="grid min-w-0 gap-3 sm:grid-cols-3">
                @foreach(['physical' => 'Fizikai készlet', 'available' => 'Kitárolható készlet', ...(($readAccess?->values() ?? true)?['stock_value' => 'Fizikai készletérték (aktuális árakon)']:[])] as $metric => $label)
                    <div class="min-w-0 rounded-lg border border-gray-200 bg-white p-4"><dt class="text-xs text-gray-600">{{ $label }} <x-context-help :concept="$metric" :label="$label.' értelmezése'" /></dt><dd data-warehouse-metric="{{ $metric }}" class="mt-2 break-words text-xl font-semibold tabular-nums text-gray-900">{{ $inventorySummary[$metric] === null ? 'Nem állapítható meg' : ($metric === 'stock_value' ? \App\Support\StockValue::format($inventorySummary[$metric]).' Ft' : \App\Support\StockQuantity::format($inventorySummary[$metric])) }}</dd></div>
                @endforeach
            </dl>
            <div class="grid min-w-0 items-start gap-4 md:grid-cols-2 xl:grid-cols-3" data-statistics-charts>
                @foreach($report->charts as $key => $chart)
                    @include('warehouses.statistics-chart', $chart + ['key' => $key, 'chartData' => $chart])
                @endforeach
            </div>
            <p class="text-sm text-gray-600">{{ \App\Support\WarehouseStatisticsReport::CAPACITY_NOTE }}</p>
            @if($warehouseId === null)<x-stock-distribution :$context :$warehouseBars :value="$inventorySummary['stock_value'] ?? null" route-name="warehouses.statistics" id="warehouse-distribution" />@endif
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach($report->counters as $key => $counter)
                    <div class="rounded-lg border border-gray-200 bg-white p-4"><dt class="text-sm text-gray-600">{{ $counter['label'] }}</dt><dd class="mt-1 text-2xl font-semibold tabular-nums" data-statistic="{{ $key }}">{{ $counter['value'] }}</dd></div>
                @endforeach
            </dl>
        @endif
    </div>
</x-warehouse-layout>
