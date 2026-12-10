@props(['context'=>''])
<x-app-layout><x-slot:pageActions><x-module-navigation label="Partnermodul nézetei">
    <x-topbar-action :href="\App\Support\PartnerListContext::url($context)" label="Partnerlista" short-label="Partnerlista" icon="list" :current="!request()->routeIs('partners.statistics')" />
    @if(\App\Support\StockAnalysisScope::partnerAnalysisAllowed(auth()->user()))<x-topbar-action :href="route('partners.statistics',array_filter(['context'=>$context]))" label="Statisztika" short-label="Statisztika" icon="chart" :current="request()->routeIs('partners.statistics')" />@endif
</x-module-navigation></x-slot:pageActions>{{ $slot }}</x-app-layout>
