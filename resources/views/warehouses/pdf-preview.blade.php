<x-warehouse-layout :$warehouse :$context :$detailContext>
    <div class="app-page space-y-4 py-4">
        <x-page-toolbar title="PDF-leltárív" :description="$warehouse->warehouse_name" />
        <x-operation-feedback />
        @include('warehouses.inventory-pdf', ['inline'=>true])
    </div>
</x-warehouse-layout>
