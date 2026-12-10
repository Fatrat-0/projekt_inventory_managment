@php($menuId = 'warehouse-actions-'.$warehouse->warehouse_id.'-'.$variant)
<x-listing-record-menu :menu-id="$menuId" :label="$warehouse->warehouse_name">
        @can('configure-warehouse', $warehouse)<a role="menuitem" href="{{ route('warehouses.edit', ['warehouse' => $warehouse, 'context' => $context]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Szerkesztés</a>@endcan
        <a role="menuitem" href="{{ route('products.index', ['warehouse_id' => $warehouse->warehouse_id]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Termékek</a>
        <a role="menuitem" href="{{ route('movements.index', ['warehouse_id' => $warehouse->warehouse_id]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Mozgások</a>
        <a role="menuitem" href="{{ route('warehouses.show', ['warehouse' => $warehouse, 'context' => $context]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Adatlap és készlet</a>
        <a role="menuitem" href="{{ route('warehouses.statistics', ['warehouse_id' => $warehouse->warehouse_id, 'context' => $context]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Statisztikák</a>
        <a role="menuitem" href="{{ route('warehouses.floor-plan.show', ['warehouse' => $warehouse, 'context' => $context]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Alaprajz</a>
        <a role="menuitem" href="{{ route('warehouses.locations.index', ['warehouse' => $warehouse, 'context' => $context]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Tárhelyek és kapacitás</a>
        @can('configure-warehouse', $warehouse)<div class="mt-1 border-t border-gray-100 pt-1">
        @if($warehouse->is_in_use)
            <button type="button" role="menuitem" disabled class="w-full cursor-not-allowed rounded-md px-3 py-2 text-left text-gray-400">Törlés</button>
            <p class="px-3 pb-2 text-xs text-gray-500">Kapcsolódó készletadatok vagy bizonylatok miatt nem törölhető.</p>
        @else
        <form method="POST" action="{{ route('warehouses.destroy', $warehouse) }}" onsubmit="if (!confirm('Biztosan törlöd ezt a raktárt?')) return false; this.closest('[popover]').hidePopover();">
            @csrf @method('DELETE')
            <input type="hidden" name="context" value="{{ $context }}">
            <button role="menuitem" class="w-full rounded-md px-3 py-2 text-left text-red-600 hover:bg-red-50 focus:bg-red-50 focus:outline-none">Törlés</button>
        </form>
        @endif
        </div>
@endcan
</x-listing-record-menu>
