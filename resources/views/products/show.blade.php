<x-product-layout :context="$context ?? ''">
    <div class="app-page space-y-4 py-4 [overflow-wrap:anywhere]">
        <a href="{{ \App\Support\ListingReturnContext::url('products.index', $context) }}" class="inline-flex text-sm font-medium text-indigo-700 hover:underline">← Termékek</a>
        <x-page-toolbar :title="$product->product_name" :description="$product->sku">
            @if($readAccess?->hasLocal() ?? true)<a href="{{ route('stock.index', ['product_id' => $product->product_id]) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-indigo-700">Raktári készlet</a>@endif
            @can('manage-master-data')<a href="{{ route('products.edit', ['product' => $product, 'context' => $context]) }}" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white">Termék szerkesztése</a>@endcan
        </x-page-toolbar>
        @php
            $physical = (int)($product->total_stock ?? 0);
            $quarantined = (int)($product->total_quarantined ?? 0);
        @endphp
        @if($readAccess?->hasLocal() ?? true)
        <dl class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,12rem),1fr))] gap-3">
            @foreach(['Fizikai készlet' => $physical, 'Kiadható készlet' => $product->total_available, 'Elkülönített készlet' => $quarantined] as $label => $quantity)
                <div class="min-w-0 rounded-lg border border-gray-200 bg-white p-4"><dt class="text-xs text-gray-500">{{ $label }}</dt><dd class="dashboard-text mt-2 text-2xl font-semibold tabular-nums text-gray-900">{{ \App\Support\StockQuantity::format($quantity) }}</dd></div>
            @endforeach
        </dl>
        <p class="text-xs text-gray-500">A jogosult raktárkörre összesítve, {{ number_format($product->stocks_count, 0, ',', ' ') }} raktári készletsorból. Az úton lévő árut a raktári készlet még nem tartalmazza.</p>
        @else<p class="text-sm text-gray-600">Nincs jogosult raktári készletnézet. A termékkatalógus készletadat nélkül olvasható.</p>@endif
        <dl class="grid gap-4 rounded-lg border border-gray-200 bg-white p-5 sm:grid-cols-2">
            <div class="min-w-0"><dt class="text-xs text-gray-500">Cikkszám</dt><dd class="dashboard-text mt-1 font-mono text-sm text-gray-900">{{ $product->sku }}</dd></div>
            <div class="min-w-0"><dt class="text-xs text-gray-500">Kategória</dt><dd class="dashboard-text mt-1 text-sm text-gray-900">{{ $product->category?->category_name ?? 'Nincs megadva' }}</dd></div>
            @if($readAccess?->values() ?? true)<div><dt class="text-xs text-gray-500">Egységár</dt><dd class="mt-1 text-sm text-gray-900">{{ number_format($product->price, 2, ',', ' ') }} Ft</dd></div>@endif
            <div><dt class="text-xs text-gray-500">Termék saját globális minimuma</dt><dd class="mt-1 text-sm text-gray-900">{{ $product->min_stock_override === null ? 'Nincs felülbírálva' : number_format($product->min_stock_override, 0, ',', ' ').' db' }}</dd></div>
        </dl>
        @if($packaging = $product->defaultPackaging)
            <section class="min-w-0 space-y-3 rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="product-packaging-title">
                <h2 id="product-packaging-title" class="font-semibold text-gray-900">Alapértelmezett csomagolás</h2>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div class="min-w-0"><dt class="text-xs text-gray-500">Csomagolás</dt><dd class="break-words">{{ $packaging->name }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Darab csomagolásonként</dt><dd>{{ number_format($packaging->pieces_per_package, 0, ',', ' ') }} db</dd></div>
                    @if($packaging->gross_weight_kg !== null)
                        <div><dt class="text-xs text-gray-500">Bruttó tömeg</dt><dd>{{ number_format($packaging->gross_weight_kg, 3, ',', ' ') }} kg</dd></div>
                    @endif
                    @foreach(['width_cm' => 'Külső szélesség', 'depth_cm' => 'Külső mélység', 'height_cm' => 'Külső magasság'] as $key => $label)
                        @if($packaging->{$key} !== null)
                            <div><dt class="text-xs text-gray-500">{{ $label }}</dt><dd>{{ number_format($packaging->{$key}, 2, ',', ' ') }} cm</dd></div>
                        @endif
                    @endforeach
                    @if($packaging->barcode !== null)
                        <div><dt class="text-xs text-gray-500">Csomagolási vonalkód</dt><dd class="break-all font-mono">{{ $packaging->barcode }}</dd></div>
                    @endif
                </dl>
            </section>
        @endif
        <div class="flex flex-wrap gap-3">
            @if($readAccess?->hasLocal() ?? true)<a href="{{ route('movements.index', ['product_id' => $product->product_id]) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm text-indigo-700">Készletmozgások</a>@endif
            @if($quarantined > 0)<a href="{{ route('quality-returns.index', ['status' => 'open', 'product_id' => $product->product_id]) }}" class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">Nyitott visszáru-minősítések</a>@endif
        </div>
    </div>
</x-product-layout>
