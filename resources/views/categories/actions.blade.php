@php($menuId = 'category-actions-'.$category->category_id.'-'.$variant)
<x-listing-record-menu :menu-id="$menuId" :label="$category->category_name">
        @if($readAccess?->values() ?? true)<a role="menuitem" href="{{ route('categories.edit', ['category' => $category, 'context' => $context]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Szerkesztés</a>@endif
        <a role="menuitem" href="{{ route('products.index', ['category_id' => $category->category_id]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Termékek az ágban</a>
        @if($readAccess?->values() ?? true)<div class="mt-1 border-t border-gray-100 pt-1">
        @if($category->products_count > 0 || $category->children_count > 0)
            <button type="button" role="menuitem" disabled class="w-full cursor-not-allowed rounded-md px-3 py-2 text-left text-gray-400">Törlés</button>
            <p class="px-3 pb-2 text-xs text-gray-500">Termék vagy alkategória tartozik hozzá; előbb sorold át ezeket.</p>
        @else
        <form method="POST" action="{{ route('categories.destroy', $category) }}" onsubmit="if (!confirm('Biztosan törlöd ezt a kategóriát?')) return false; this.closest('[popover]').hidePopover();">
            @csrf @method('DELETE')
            <input type="hidden" name="context" value="{{ $context }}">
            <button role="menuitem" class="w-full rounded-md px-3 py-2 text-left text-red-600 hover:bg-red-50 focus:bg-red-50 focus:outline-none">Törlés</button>
        </form>
        @endif
        </div>@endif
</x-listing-record-menu>
