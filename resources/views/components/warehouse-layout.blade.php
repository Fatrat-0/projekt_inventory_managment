@props(['warehouse' => null, 'context' => '', 'detailContext' => '', 'storageContext' => ''])
@inject('relocationPolicy', \App\Policies\WarehouseRelocationPolicy::class)

<x-app-layout>
    @if($warehouse)
        <x-slot:pageActions>
            @php
                $params = array_filter(['warehouse' => $warehouse, 'context' => $context, 'detail_context' => $detailContext, 'storage_context' => $storageContext]);
                $canManage = in_array(auth()->user()->role, ['admin', 'manager'], true);
                $overview = $canManage
                    ? \App\Support\WarehouseStockContext::url($warehouse, $detailContext, $context, jumpToStock: false)
                    : route('stock.index', ['warehouse_id' => $warehouse->warehouse_id]);
            @endphp
            <x-module-navigation label="Raktári nézetek">
                <x-topbar-action :href="$overview" :label="$canManage ? 'Áttekintés' : 'Raktári készlet'" :short-label="$canManage ? 'Áttekintés' : 'Készlet'" icon="warehouse" :current="request()->routeIs('warehouses.show', 'warehouses.inventory-preview')" />
                <x-topbar-action :href="\App\Support\WarehouseStorageContext::url($warehouse, $storageContext, \Illuminate\Support\Arr::except($params, ['warehouse', 'storage_context']))" label="Tárhelyek és kapacitás" short-label="Tárhelyek" icon="layers" :current="request()->routeIs('warehouses.locations.*', 'warehouses.storage-systems.*')" />
                <x-topbar-action :href="route('warehouses.floor-plan.show', $params)" label="Tervrajz" short-label="Tervrajz" icon="grid" :current="request()->routeIs('warehouses.floor-plan.*')" />
                @if($relocationPolicy->canAccessWarehouse(auth()->user(), (int) $warehouse->getKey()))
                    <x-topbar-action :href="route('warehouses.load-checks.index', $params)" label="Terhelésellenőrzések" short-label="Mérések" icon="document" :current="request()->routeIs('warehouses.load-checks.*')" />
                    <x-topbar-action :href="route('warehouses.relocations.index', $params)" label="Áthelyezési előzmények" short-label="Áthelyezés" icon="activity" :current="request()->routeIs('warehouses.relocations.*')" />
                @endif
                @if($readAccess?->coworkers((int)$warehouse->getKey()))
                    <x-topbar-action :href="route('warehouses.coworkers', $params)" label="Munkatársak" short-label="Munkatársak" icon="users" :current="request()->routeIs('warehouses.coworkers')" />
                @endif
            </x-module-navigation>
        </x-slot:pageActions>
    @elseif(isset($pageActions))
        <x-slot:pageActions>{{ $pageActions }}</x-slot:pageActions>
    @elseif(request()->routeIs('warehouses.index', 'warehouses.statistics'))
        <x-slot:pageActions>
            <x-module-navigation label="Raktármodul nézetei">
                @if($readAccess?->hasLocal() ?? true)<x-topbar-action :href="\App\Support\WarehouseListContext::url($context)" label="Raktárlista" short-label="Raktárlista" icon="list" :current="request()->routeIs('warehouses.index')" />@endif
                <x-topbar-action :href="route('warehouses.statistics', $context !== '' ? ['context' => $context] : [])" label="Statisztika" short-label="Statisztika" icon="chart" :current="request()->routeIs('warehouses.statistics')" />
            </x-module-navigation>
        </x-slot:pageActions>
    @endif
    {{ $slot }}
</x-app-layout>
