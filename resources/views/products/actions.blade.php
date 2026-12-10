<x-listing-record-menu :menu-id="'product-actions-'.$product->product_id.'-'.$variant" :label="$product->product_name">
    <a role="menuitem" href="{{ route('products.show', ['product' => $product, 'context' => $context]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Adatlap</a>
    @can('manage-master-data')<a role="menuitem" href="{{ route('products.edit', ['product' => $product, 'context' => $context]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Szerkesztés</a>@endcan
    <a role="menuitem" href="{{ route('stock.index', ['product_id' => $product->product_id]) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Raktári készlet</a>
    @can('manage-master-data')<form method="POST" action="{{ route('products.destroy', $product) }}" class="mt-1 border-t border-gray-100 pt-1"
        onsubmit="return confirm('Biztosan törölni szeretnéd ezt a terméket?');">
        @csrf @method('DELETE')
        <input type="hidden" name="context" value="{{ $context }}">
        <button type="submit" role="menuitem" class="w-full rounded-md px-3 py-2 text-left text-red-700 hover:bg-red-50 focus:bg-red-50 focus:outline-none">Törlés</button>
    </form>@endcan
</x-listing-record-menu>
