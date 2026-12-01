<div class="space-y-1 text-sm tabular-nums">
    <p data-listing-field="default_item_min_stock"><span class="text-gray-500">Termékenkénti alapminimum:</span> {{ $category->default_item_min_stock === null ? 'Nincs beállítva' : \App\Support\StockQuantity::format($category->default_item_min_stock) }}</p>
    <p data-listing-field="aggregate_min_stock"><span class="text-gray-500">Kategóriaág minimuma:</span> {{ $category->aggregate_min_stock === null ? 'Nincs beállítva' : \App\Support\StockQuantity::format($category->aggregate_min_stock) }}</p>
</div>
