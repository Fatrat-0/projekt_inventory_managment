<section id="category-alerts" tabindex="-1" aria-labelledby="category-alerts-title" class="min-w-0 overflow-hidden rounded-lg border border-gray-200 bg-white">
        <x-dashboard-panel-header id="category-alerts-title" title="Kategóriahiányok" :count="$lowStockCategoryCount"
            :href="$canManage ? route('categories.index') : route('products.index')" :link-label="$canManage ? 'Összes kategória' : 'Terméklista'"
            description="A teljes kategóriarészfa kitárolható készlete számít, minden raktárból, az összes alkategóriával együtt. A legnagyobb darabszámú hiányok jelennek meg elöl." />
        <x-dashboard-list :items="$lowStockCategories" kind="category" :as-of="$asOf" :can-manage="$canManage" />
    </section>
