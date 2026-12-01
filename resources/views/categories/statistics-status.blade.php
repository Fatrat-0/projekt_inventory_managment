<span data-category-status="{{ $category->stock_status }}" class="mt-1 inline-block rounded px-2 py-0.5 text-xs {{ $category->stock_status === 'low' ? 'bg-red-50 text-red-800' : ($category->stock_status === 'unknown' ? 'bg-amber-50 text-amber-900' : 'bg-gray-100 text-gray-700') }}">{{ \App\Queries\CategoryStatistics::STATUSES[$category->stock_status] }}</span>
@if($category->stock_status === 'low')<p class="mt-1 text-xs text-red-700">Hiány: {{ \App\Support\StockQuantity::format($category->shortage) }}</p>@endif
@if($category->aggregate_min_stock === 0)<p class="mt-1 text-xs text-gray-500">Beállított nulla minimum</p>@endif
@if($category->low_descendant_count)<p class="mt-1 text-xs text-red-700">{{ $category->low_descendant_count }} hiányos leszármazott</p>@endif
@if($category->hierarchy_issue)<p class="mt-1 text-xs text-amber-900">Körkörös hierarchia</p>@endif
