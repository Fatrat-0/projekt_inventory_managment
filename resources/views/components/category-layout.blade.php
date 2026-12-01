@props(['context' => ''])
<x-app-layout>
    <x-slot:pageActions>
        <nav aria-label="Kategóriamodul nézetei" class="flex flex-wrap items-center gap-1">
            <x-topbar-action :href="\App\Support\CategoryListContext::url($context)" label="Kategórialista" short-label="Kategórialista" icon="list" :current="!request()->routeIs('categories.statistics')" />
            <x-topbar-action :href="route('categories.statistics', $context ? ['context' => $context] : [])" label="Statisztika" short-label="Statisztika" icon="chart" :current="request()->routeIs('categories.statistics')" />
        </nav>
    </x-slot:pageActions>
    {{ $slot }}
</x-app-layout>
