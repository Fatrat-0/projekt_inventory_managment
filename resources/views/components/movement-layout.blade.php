<x-app-layout>
    <x-slot:pageActions>
        <x-module-navigation label="Készletmozgások nézetei">
            <x-topbar-action :href="route('movements.index')" label="Mozgásnapló" short-label="Mozgások" icon="activity" :current="request()->routeIs('movements.index')" />
            <x-topbar-action :href="route('quality-returns.index')" label="Minősítés" short-label="Minősítés" icon="tasks" :current="request()->routeIs('quality-returns.index')" />
        </x-module-navigation>
    </x-slot:pageActions>
    {{ $slot }}
</x-app-layout>
