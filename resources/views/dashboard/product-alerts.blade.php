<section aria-labelledby="product-alerts-title" class="min-w-0 overflow-hidden rounded-lg border border-gray-200 bg-white">
        <x-dashboard-panel-header id="product-alerts-title" title="Termékhiányok" :count="$lowStockProductCount"
            :href="(auth()->user()->role === 'admin' || $scopeMode==='network') ? route('stock.shortages',['mode'=>'global','scope'=>'network']) : route('products.index', ['stock_status' => 'low'])" link-label="Összes hiány"
            :description="((auth()->user()->role==='admin' || $scopeMode==='network') ? 'A kitárolható készlet és a globális termékminimum a teljes hálózatra vonatkozik.' : 'A kitárolható készletet és a helyi minimumokat a jogosult raktárkörben összesítjük.').' A legnagyobb darabszámú hiányok jelennek meg elöl.'" />
        <x-dashboard-list :items="$lowStockProducts" kind="product" :as-of="$asOf" :can-manage="$canManage" />
    </section>
