@props(['context'=>''])
<x-app-layout>
    <x-slot:pageActions>
        <x-module-navigation label="Készletmodul nézetei">
            @if($readAccess?->hasLocal() ?? true)<x-topbar-action :href="\App\Support\StockListContext::url($context)" label="Készletlista" short-label="Készletlista" icon="list" :current="request()->routeIs('stock.index')" />@endif
            @if(\App\Support\StockAnalysisScope::navigationAllowed(auth()->user()))
                <x-topbar-action :href="route('stock.statistics', array_filter(['context'=>$context]))" label="Statisztika" short-label="Statisztika" icon="chart" :current="request()->routeIs('stock.statistics')" />
                <x-topbar-action :href="route('stock.shortages', array_filter(['context'=>$context]))" label="Készlethiányok" short-label="Készlethiányok" icon="warning" :current="request()->routeIs('stock.shortages','stock.replenishment')" />
            @endif
        </x-module-navigation>
    </x-slot:pageActions>
    {{ $slot }}
</x-app-layout>
