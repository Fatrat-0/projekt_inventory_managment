@switch($field)
    @case('products_count')<span class="font-medium">{{ $category->metrics['products_count'] ?? 'Nem állapítható meg' }}</span><span class="ml-1 text-xs text-gray-500">termékfajta</span>@break
    @case('stock')<p class="font-semibold">Kitárolható: <span data-metric="available">{{ \App\Support\StockQuantity::format($category->metrics['available']) }}</span></p><p class="mt-1 text-xs text-gray-500">Fizikai: <span data-metric="physical">{{ \App\Support\StockQuantity::format($category->metrics['physical']) }}</span></p>@break
    @case('stock_value'){{ $category->metrics['stock_value'] === null ? 'Nem állapítható meg' : \App\Support\StockValue::format($category->metrics['stock_value']).' Ft' }}@break
    @case('aggregate_min_stock')<p>{{ $category->aggregate_min_stock === null ? 'Nincs beállítva' : \App\Support\StockQuantity::format($category->aggregate_min_stock) }}</p>@if($filters['warehouse_id'])<p class="mt-1 text-xs text-gray-500">Globálisan: {{ \App\Support\StockQuantity::format($category->global_metrics['available']) }}</p>@endif @break
    @case('status')@include('categories.statistics-status')@break
    @case('transit'){{ \App\Support\StockQuantity::format($category->metrics['transit']) }}@break
@endswitch
