<x-listing-record-menu :menu-id="'transfer-actions-'.$transfer->id.'-'.$variant" :label="$transfer->transfer_number">
    <x-transfer-actions :$transfer :$context menu />
    <a role="menuitem" href="{{ route('export.transfer', $transfer) }}" class="block rounded-md px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50">Szállítólevél (PDF)</a>
</x-listing-record-menu>
