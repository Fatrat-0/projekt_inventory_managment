<?php

use App\Models\{InventoryMovement, Product, Shipment, ShipmentDispatch, User, Vehicle, Warehouse};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB, Hash};

require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath($database)) {
    throw new RuntimeException('Csak saját böngészős tesztadatbázison futtatható.');
}
$user = User::firstOrCreate(['email' => 'timezone-ux@example.test'], ['name' => 'Időzóna próbafelhasználó', 'role' => 'manager',
    'password' => Hash::make('browser-test-password'), 'email_verified_at' => now()]);
$user->forceFill(['email_verified_at' => now()])->save();
$warehouse = Warehouse::firstOrCreate(['warehouse_name' => 'Időzóna UX próbaraktár']);
if (!$user->warehouseMemberships()->where('warehouse_id', $warehouse->getKey())->exists()) $user->addWarehouseMembership($warehouse->getKey(), ['supervisor']);
$product = Product::firstOrCreate(['sku' => 'TZ-UX-DEMO'], ['category_id' => 1, 'product_name' => 'Időzóna próba', 'price' => 100]);
foreach (['2026-11-20 11:00:00', '2026-11-21 11:00:00', '2026-12-27 11:00:00'] as $index => $time) {
    InventoryMovement::unguarded(fn () => InventoryMovement::firstOrCreate(['reference' => 'TZ-UX-'.$index], ['product_id' => $product->getKey(), 'warehouse_id' => 1,
        'user_id' => $user->id, 'type' => 'in', 'quantity' => 1, 'created_at' => $time, 'updated_at' => $time]));
}
if (($argv[1] ?? '') === 'history') {
    InventoryMovement::unguarded(fn () => InventoryMovement::firstOrCreate(['reference' => 'TZ-UX-OLD'], ['product_id' => $product->getKey(), 'warehouse_id' => $warehouse->getKey(),
        'user_id' => $user->id, 'type' => 'in', 'quantity' => 11, 'created_at' => '2026-10-25 01:30:00', 'updated_at' => '2026-10-25 01:30:00']));
}


$vehicle = Vehicle::firstOrCreate(['name'=>'Időzóna próbajármű']);
foreach (['Aktuális késés'=>'draft', 'Korábbi késés'=>'in_transit'] as $reference=>$status) {
    $shipment = Shipment::firstOrCreate(['reference'=>$reference], ['origin_warehouse_id'=>$warehouse->getKey(), 'user_id'=>$user->id,
        'planning_mode'=>'transfer_intent', 'status'=>$status, 'planned_departure_at'=>$status==='draft'?'2026-12-27 11:35:00':'2026-12-27 08:00:00']);
    if ($shipment->wasRecentlyCreated) $shipment->forceFill(['created_at'=>'2026-12-27 07:00:00'])->save();
    if ($status==='in_transit') ShipmentDispatch::firstOrCreate(['shipment_id'=>$shipment->id], ['actor_id'=>$user->id,'vehicle_id'=>$vehicle->id,
        'dispatched_at'=>'2026-12-27 11:15:00','snapshot'=>[]]);
}

echo json_encode(['warehouse_id' => $warehouse->getKey()]);
