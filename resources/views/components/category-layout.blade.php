@props(['context' => ''])
<x-app-layout>
    <x-slot:pageActions>
        <x-module-navigation label="Kategóriamodul nézetei">
            <x-topbar-action :href="\App\Support\CategoryListContext::url($context)" label="Kategórialista" short-label="Kategórialista" icon="list" :current="!request()->routeIs('categories.statistics')" />
            @if($readAccess?->quantitativeAnalysis() ?? true)<x-topbar-action :href="route('categories.statistics', $context ? ['context' => $context] : [])" label="Statisztika" short-label="Statisztika" icon="chart" :current="request()->routeIs('categories.statistics')" />@endif
        </x-module-navigation>
    </x-slot:pageActions>
    {{ $slot }}
</x-app-layout>
