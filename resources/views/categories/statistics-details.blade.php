<details class="mt-2 text-xs font-normal text-gray-600" data-category-details>
    <summary aria-label="Készletbontás: {{ $category->category_name }}" title="Részletes készletbontás" class="inline-flex cursor-pointer list-none rounded p-1 text-gray-500 hover:bg-indigo-50 hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500"><svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" class="h-4 w-4"><circle cx="10" cy="10" r="7.5"/><path d="M10 9v5m0-8v1" stroke-width="1.5"/></svg><span class="sr-only">Részletek</span></summary>
    <div class="mt-2 space-y-3 [overflow-wrap:anywhere]">
        <p>{{ $category->path }}</p>
        <dl class="grid min-w-0 grid-cols-2 gap-2">
            <div><dt>Közvetlen fizikai készlet</dt><dd class="font-medium tabular-nums">{{ \App\Support\StockQuantity::format($category->direct_metrics['physical']) }}</dd></div>
            <div><dt>Közvetlen termékek kitárolható készlete</dt><dd class="font-medium tabular-nums">{{ \App\Support\StockQuantity::format($category->direct_metrics['available']) }}</dd></div>
            @foreach(['direct' => 'Közvetlenül kiadható', 'assigned' => 'Tárhelyen tárolt', 'inactive' => 'Inaktív rekeszben tárolt', 'reserved' => 'Lefoglalt', 'staged' => 'Összekészített', 'quarantined' => 'Elkülönített', 'pending' => 'Betárolásra vár', 'transit' => $filters['warehouse_id'] ? 'Beérkező úton lévő készlet (látható)' : 'Úton lévő készlet (látható)'] as $key => $label)
                <div><dt>{{ $label }} a részfában <x-context-help :concept="$key === 'transit' && $filters['warehouse_id'] ? 'incoming' : $key" :label="$label.' értelmezése'" /></dt><dd class="font-medium tabular-nums">{{ \App\Support\StockQuantity::format($category->metrics[$key]) }}</dd></div>
            @endforeach
            @if($readAccess?->values() ?? true)<div><dt>Fizikai készletérték (aktuális árakon)</dt><dd class="font-medium tabular-nums">{{ $category->metrics['stock_value'] === null ? 'Nem állapítható meg' : \App\Support\StockValue::format($category->metrics['stock_value']).' Ft' }}</dd></div>@endif
            <div><dt>Termékfajták a részfában</dt><dd class="font-medium tabular-nums">{{ $category->metrics['products_count'] ?? 'Nem állapítható meg' }}</dd></div>
            @if(($scopeMode ?? 'network')==='network' || ($readAccess?->admin() ?? true))<div><dt>Globális minimum alatti termékek</dt><dd class="font-medium tabular-nums">{{ $category->global_metrics['low_products_count'] ?? 'Nem állapítható meg' }}</dd></div>@endif
        </dl>
        <p>A foglalás az áru részhalmaza. A termék- és a kategóriaminimum külön küszöb; a termékminimum nem öröklődik a távolabbi szülőkből.</p>
        <p>{{ $filters['warehouse_id'] ? 'A termékfajták száma az ebben a raktárban készletsorral rendelkező egyedi termékeket tartalmazza, nulla készletnél is.' : 'A termékfajták száma a részfa minden egyedi termékét tartalmazza, készletsor nélkül is.' }}</p>
        <div class="flex flex-wrap gap-x-3 gap-y-1"><a href="{{ route('stock.index', array_filter(['category_id' => $category->getKey(), 'warehouse_id' => $filters['warehouse_id']])) }}" class="font-medium text-indigo-700 underline">Készlet az ágban</a><a href="{{ route('products.index', ['category_id' => $category->getKey()]) }}" class="font-medium text-indigo-700 underline">Termékek az ágban (globális)</a></div>
    </div>
</details>
