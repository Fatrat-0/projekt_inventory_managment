<?php

namespace App\Support;

class ListingColumns
{
    public static function forRoute(?string $route): array
    {
        $columns = match (in_array($route, ['categories.statistics','stock.shortages','products.abc','products.statistics','partners.statistics','users.access-overview'], true) || (str_starts_with($route ?? '', 'warehouses.') && substr_count($route, '.') === 2) ? $route : explode('.', $route ?? '')[0]) {
            'users.access-overview'=>[
                'name'=>['Raktár',true],
                'active_members'=>['Aktív helyi munkatársak',false,true],
                'supervise'=>['Használható helyi felügyelők',false,true],
                'status'=>['Hozzáférési állapot',true], 'details'=>['Részletek',true],
                'members'=>['Helyi munkatársak részletesen',false,false,['active_members'=>'Aktív tagok','inactive_members'=>'Inaktív fiókok tagságai'],true],
                'usable_members'=>['Használható helyi hozzáférések',false,false],
                'permissions'=>['Műveleti jogosultságok',false,false,['supervise'=>'Felügyelet','request'=>'Igénylés','pick'=>'Kitárolás','receive'=>'Átvétel','operate'=>'Belső áthelyezés'],true],
                'inactive_members'=>['Inaktív fiókok tagságai',false,false],
                'request'=>['Igénylési jogosultság',false,false],
                'pick'=>['Kitárolási jogosultság',false,false], 'receive'=>['Átvételi jogosultság',false,false],
                'operate'=>['Belső áthelyezési jogosultság',false,false],
                'actions'=>['Fiókok',false,false]],
            'partners.statistics' => ['identity'=>['Partner',true],'type'=>'Jelenlegi típus','external_in'=>'Külső bevételezés','external_out'=>'Külső kiadás','return_in'=>'Bejövő visszáru','return_out'=>'Kimenő visszáru','movement_count'=>'Könyvelési sorok','product_count'=>'Termékfajták','latest'=>'Utolsó mozgás (Budapest)','actions'=>['Kapcsolódó napló',false,false]],
            'products.statistics' => ['identity'=>['Termék és cikkszám',true], 'category'=>'Kategória', 'quantity'=>'Fizikai készlet', 'available'=>'Kitárolható készlet', 'value'=>'Fizikai készletérték','external_in'=>'Időszaki külső bevételezés','external_out'=>'Időszaki külső kiadás','status'=>['Készlet és aktivitás',true],'price'=>['Egységár',false,false]],
            'products.abc' => ['identity'=>['Termék és cikkszám',true], 'category'=>'Kategória','quantity'=>'Elemzett mennyiség','price'=>'Egységár','value'=>'Elemzési érték','shares'=>'Értékarányok','class'=>['ABC-osztály',true]],
            'stock.shortages' => ['product' => ['Termék és állapot', true], 'warehouse' => 'Raktár', 'stock' => ['Készlet és minimum', false, true, ['available'=>'Kitárolható', 'minimum'=>'Minimum']], 'problem' => ['Hiány', true], 'progress' => 'Utánpótlás', 'actions'=>['Műveletek',true]],
            'categories.statistics' => ['category_name' => ['Kategória', true], 'products_count' => 'Termékfajták',
                'stock' => ['Készlet', false, true, ['available' => 'Kitárolható', 'physical' => 'Fizikai']],
                'stock_value' => 'Fizikai készletérték', 'aggregate_min_stock' => ['Kategóriaág minimuma', false],
                'status' => ['Állapot', true], 'transit' => ['Úton lévő készlet', false, false]],
            'warehouses.locations.index' => [
                'code' => ['Azonosító', true], 'name' => 'Megnevezés', 'kind' => ['Típus', false, false],
                'location_count' => ['Tárhelyek száma', false, false], 'status' => ['Állapot', true], 'capacity' => 'Szabad teherbírás',
            ],
            'warehouses.load-checks.index' => [
                'product' => ['Termék', true], 'location' => 'Tárolóhely', 'quantity' => 'Darabszám',
                'weight' => ['Nyilvántartott tömeg', false, false], 'status' => ['Állapot', true],
            ],
            'products' => ['sku' => 'Cikkszám (SKU)', 'product_name' => ['Terméknév', true], 'category' => 'Kategória', 'stock' => 'Készlet és minimum', 'price' => 'Egységár', 'value' => 'Készletérték', 'actions' => ['Műveletek', true]],
            'stock' => ['product_name' => ['Termék', true], 'sku' => 'Cikkszám (SKU)', 'warehouse_name' => 'Raktár', 'quantity' => 'Fizikai készlet', 'available' => 'Közvetlenül kiadható', 'quarantined_quantity' => ['Elkülönített készlet', true], 'min_quantity' => 'Helyi minimum', 'actions' => ['Műveletek', true]],
            'movements' => ['created_at' => 'Dátum', 'type' => 'Mozgás típusa', 'product_name' => ['Termék', true], 'warehouse_name' => 'Raktár', 'quantity' => 'Mennyiség', 'user_name' => 'Rögzítette', 'reference' => ['Hivatkozás', false, false]],
            'transfers' => ['created_at' => 'Dátum', 'product_name' => ['Termék', true], 'quantity' => 'Mennyiség', 'status' => ['Állapot', true], 'route' => 'Útvonal', 'actions' => ['Műveletek', true]],
            'shipments' => ['created_at' => 'Létrehozás ideje', 'reference' => ['Hivatkozás', true], 'status' => 'Állapot', 'route' => 'Útvonal', 'vehicle' => 'Jármű', 'progress' => 'Átvett megállók'],
            'partners' => ['name' => ['Név / Cégnév', true], 'type' => 'Típus', 'email' => 'E-mail', 'phone' => 'Telefon', 'actions' => ['Műveletek', true]],
            'categories' => ['category_name' => ['Kategória', true],
                'counts' => ['Termékek és alkategóriák', false, true, ['products_count' => 'Közvetlen termékek', 'children_count' => 'Közvetlen alkategóriák']],
                'minimums' => ['Minimumok', false, true, ['default_item_min_stock' => 'Termékenkénti alapminimum', 'aggregate_min_stock' => 'Kategóriaág minimuma']],
                'actions' => ['Műveletek', true]],
            'warehouses' => ['warehouse_name' => ['Raktár neve', true], 'location' => 'Cím', 'products_count' => 'Készleten lévő termékfajták', 'total_quantity' => 'Összkészlet', 'actions' => ['Műveletek', true]],
            'quality-returns' => ['created_at' => 'Beérkezés', 'product_name' => ['Termék', true], 'warehouse_name' => 'Raktár', 'original_quantity' => 'Eredeti', 'released_quantity' => 'Felszabadítva', 'scrapped_quantity' => 'Selejtezve', 'remaining_quantity' => 'Hátralévő', 'status' => ['Állapot', true], 'actions' => ['Művelet', true]],
            'users' => ['name' => ['Név', true], 'email' => 'E-mail', 'role' => ['Globális szerepkör', true],
                'memberships_count' => 'Raktári hozzáférés', 'state' => ['Állapot', true], 'created_at' => 'Fiók létrehozása', 'actions' => ['Műveletek', true]],
            'vehicle-pages' => ['name' => ['Megnevezés', true], 'registration_number' => 'Rendszám', 'payload_capacity_grams' => 'Hasznos teherbírás',
                'pallet_slots_capacity' => 'Raklaphelykapacitás', 'active' => ['Állapot', true], 'note' => 'Megjegyzés', 'actions' => ['Műveletek', true]],
            'warehouse-picking-pages' => [
                'intent_product' => ['Igény és termék', true, true, ['reference' => '', 'product_name' => '', 'sku' => '']],
                'route' => ['Útvonal', false, true, ['from_warehouse' => 'Forrásraktár', 'to_warehouse' => 'Célraktár']],
                'quantities' => ['Mennyiségek', false, true, ['expected_quantity' => 'Kért', 'staged_quantity' => 'Kitárolt', 'remaining_quantity' => 'Hátralévő']],
                'state_priority' => ['Állapot és prioritás', true, true, ['status' => '', 'priority' => '']],
            ],
            'warehouse-receiving-pages' => [
                'shipment_reference' => ['Fuvar és hivatkozás', true, true, ['shipment_id' => '', 'reference' => '']],
                'route' => ['Útvonal', false, true, ['origin_warehouse' => 'Forrásraktár', 'warehouse_name' => 'Célraktár', 'position' => 'Megálló']],
                'quantities' => ['Mennyiségek', false, true, ['item_count' => 'Tételszám', 'received_quantity' => 'Átvett', 'remaining_quantity' => 'Még átvehető']],
                'state_dispatch' => ['Állapot és feladás', true, true, ['status' => '', 'planned_departure_at' => 'Tervezett feladás', 'dispatched_at' => 'Tényleges feladás']],
            ],
            'warehouse-putaway-pages' => [
                'product_origin' => ['Termék és eredet', true, true, ['product_name' => '', 'sku' => '', 'origin' => '', 'reference' => '']],
                'destination_time' => ['Célraktár és időpont', false, true, ['warehouse_name' => '', 'received_at' => 'Átvétel']],
                'quantities' => ['Mennyiségek', false, true, ['received_quantity' => 'Átvett', 'placed_quantity' => 'Betárolt', 'pending_putaway_quantity' => 'Hátralévő']],
                'status' => ['Állapot', true],
            ],
            'transfer-intent-pages' => [
                'intent_product' => ['Igény és termék', true, true, ['reference' => '', 'product_name' => '', 'sku' => '']],
                'route' => ['Útvonal', false, true, ['from_warehouse' => 'Forrásraktár', 'to_warehouse' => 'Célraktár']],
                'quantity' => 'Mennyiség',
                'state_priority' => ['Állapot és prioritás', true, true, ['status' => '', 'priority' => '']],
                'dates' => ['Időpontok', false, true, ['created_at' => 'Létrehozva', 'requested_arrival_at' => 'Határidő']],
            ],
            'shipment-plans' => [
                'shipment_reference' => ['Fuvar és hivatkozás', true, true, ['id' => '', 'reference' => '']],
                'origin_summary' => ['Induló raktár', false, true, ['origin_warehouse' => '', 'stop_count' => 'Megállók', 'assignment_count' => 'Igények']],
                'dates' => ['Időpontok', false, true, ['planned_departure_at' => 'Tervezett indulás', 'dispatched_at' => 'Tényleges indulás', 'created_at' => 'Létrehozva']],
                'vehicle_state' => ['Jármű és állapot', true, true, ['vehicle_label' => '', 'status' => '']],
                'preparation' => ['Előkészítés', true, true, ['stock_progress' => 'Készletoldal', 'transport_progress' => 'Fuvaradatok']],
            ],
            'warehouse-relocation-pages' => [
                'relocation_product' => ['Azonosító és termék', true, true, ['reference' => '', 'product_name' => '', 'sku' => '']],
                'warehouse_name' => 'Raktár',
                'locations' => ['Rekeszek', false, true, ['from_location_code' => 'Forrásrekesz', 'to_location_code' => 'Célrekesz']],
                'quantity' => 'Mennyiség', 'actor_name' => ['Végrehajtó', false, false], 'relocated_at' => 'Időpont',
            ],
            default => [],
        };

        if ($route === 'products.abc') $columns['quantity']=request()->query('basis')==='issue'?'Időszaki külső kiadás':'Fizikai készlet';

        if ($route === 'stock.shortages' && request()->query('mode') === 'global') unset($columns['warehouse']);

        if ($access = BusinessReadAccess::current()) {
            if (!$access->values() && $route === 'categories.index') unset($columns['minimums']);
            if (!$access->values()) foreach (['price','value','stock_value','shares','class'] as $key) unset($columns[$key]);
            if (!$access->contacts() && str_starts_with($route ?? '', 'partners.')) foreach (['email','phone'] as $key) unset($columns[$key]);
            if ($route === 'categories.statistics' && !$access->admin() && !request()->attributes->get('business-read-network')) unset($columns['aggregate_min_stock'],$columns['status']);
            if (!$access->hasLocal() && str_starts_with($route ?? '', 'products.')) unset($columns['stock']);
        }
        return collect($columns)->map(fn ($definition, $key) => [
            'key' => $key,
            'label' => is_array($definition) ? $definition[0] : $definition,
            'required' => is_array($definition) && ($definition[1] ?? false),
            'defaultVisible' => !is_array($definition) || ($definition[2] ?? true),
            'numeric' => str_ends_with($key, '_quantity') || str_ends_with($key, '_count') || in_array($key, ['quantity', 'quantities', 'position', 'capacity', 'weight'], true),
            'badge' => in_array($key, ['status', 'priority', 'stock_progress', 'transport_progress'], true),
            'fields' => is_array($definition) ? ($definition[3] ?? null) : null,
            'standaloneFields' => is_array($definition) && ($definition[4] ?? false),
            'help' => is_array($definition) && array_key_exists('help', $definition) ? $definition['help'] : InventoryHelp::column($route, $key),
        ])->values()->all();
    }
}
