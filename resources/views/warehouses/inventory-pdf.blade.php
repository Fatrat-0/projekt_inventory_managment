<x-pdf-preview id="warehouse-inventory-pdf" :inline="$inline ?? false"
            :url="route('warehouses.inventory-pdf', ['warehouse' => $warehouse] + \Illuminate\Support\Arr::except($filters, ['per_page']))"
            title="Raktári leltárív előnézete" button-label="Leltárív (PDF)" :context-label="$warehouse->warehouse_name"
            :description="'Raktár: '.$warehouse->warehouse_name.'. A leltárív az alkalmazott helyi szűrést és rendezést követi, minden találattal. Vakleltárnál a rendszer szerinti mennyiségek rejtve maradnak.'"
            :options="\App\Support\WarehouseInventoryPdfOptions::DEFAULTS"
            :checkboxes="['blind_mode' => 'Vakleltár – mennyiségek elrejtése', 'show_sku' => 'Cikkszámok (SKU)', 'show_category' => 'Kategória', 'show_count_column' => 'Számolt mennyiség – üres oszlop', 'show_note_column' => 'Megjegyzés – üres oszlop', 'show_filters' => 'Szűrés és rendezés részletei', 'show_signatures' => 'Aláírási mezők']"
            :force-when="['show_count_column' => 'blind_mode']"
 />
