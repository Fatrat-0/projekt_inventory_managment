@props(['context'=>''])
<x-app-layout><x-slot:pageActions><x-module-navigation label="Termékmodul nézetei">
<x-topbar-action :href="\App\Support\ListingReturnContext::url('products.index',$context)" label="Terméklista" short-label="Terméklista" icon="list" :current="!request()->routeIs('products.statistics','products.abc')" />
@if(($readAccess?->quantitativeAnalysis() ?? \App\Support\StockAnalysisScope::navigationAllowed(auth()->user())))
<x-topbar-action :href="route('products.statistics',array_filter(['context'=>$context]))" label="Statisztika" short-label="Statisztika" icon="chart" :current="request()->routeIs('products.statistics')" />
@if($readAccess?->values() ?? true)<x-topbar-action :href="route('products.abc',array_filter(['context'=>$context]))" label="ABC-elemzés" short-label="ABC-elemzés" icon="chart" :current="request()->routeIs('products.abc')" />@endif
@endif</x-module-navigation></x-slot:pageActions>{{ $slot }}</x-app-layout>
