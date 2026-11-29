<div class="min-w-0 space-y-3 [overflow-wrap:anywhere]">
    @include('warehouses.locations.capacity-summary', ['data' => $overview])
    @foreach($overview['levels'] as $level)
        <details class="rounded border border-gray-200 bg-white">
            <summary class="cursor-pointer p-3 text-sm font-medium">{{ $level['name'] }} · {{ $level['bins']->count() }} tárhely · {{ number_format($level['units'], 0, ',', ' ') }} db tárolt áru
                @if($level['loadDiscrepancy'])
                    <span @class(['inline-flex items-center gap-1 font-semibold', 'text-rose-900' => $level['loadCritical'], 'text-amber-950' => !$level['loadCritical']])><x-icon name="warning" />{{ $level['loadCritical'] ? 'Kritikus terhelési eltérés' : 'Terhelési korlátozás' }}</span>
                @endif
            </summary>
            <div class="space-y-2 border-t border-gray-200 p-3">
                @include('warehouses.locations.capacity-summary', ['data' => $level])
                @foreach($level['bins'] as $cell)
                    <details class="rounded border border-gray-200">
                        <summary class="cursor-pointer p-3 text-sm">
                            @if($cell['loadDiscrepancy'])<x-icon name="warning" class="inline" />@endif
                            <strong>{{ $cell['code'] }}</strong> · {{ $cell['name'] }} · {{ \App\Support\WarehouseStorageOverview::STATES[\App\Support\WarehouseStorageOverview::tone($cell)] }}
                        </summary>
                        <div class="space-y-2 border-t border-gray-200 p-3">
                            @include('warehouses.locations.capacity-summary', ['data' => $cell])
                            @include('warehouses.locations.stored-products', ['stored' => $products->get($cell['id'], collect())])
                            <a href="{{ route('warehouses.locations.show', $params + ['warehouseLocation' => $cell['id']]) }}" class="inline-flex min-h-10 items-center text-sm font-medium text-indigo-700 hover:underline">Tárhely adatlapja</a>
                        </div>
                    </details>
                @endforeach
            </div>
        </details>
    @endforeach
</div>
