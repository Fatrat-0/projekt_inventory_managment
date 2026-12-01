<?php

use App\Models\{Product, Stock, TransferIntent, User, Warehouse};
use App\Services\{InventoryService, TransferIntentService, TransferStockReservationService, WarehouseTransferTaskService};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached() || DB::getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath($database)) {
    throw new RuntimeException('A mutatóteszt kizárólag az elkülönített böngészős adatbázist használhatja.');
}
$actor = User::where('email', 'warehouse-admin@example.test')->sole();
$key = fn () => (string) Str::uuid();
$sku = 'METRIC-'.Str::upper(Str::random(8));
$product = Product::create(['category_id' => 1, 'product_name' => 'Készletmutató próba', 'sku' => $sku, 'price' => '0.29']);
$source = Warehouse::create(['warehouse_name' => 'Mutató forrás '.$sku]);
$target = Warehouse::create(['warehouse_name' => 'Mutató cél '.$sku]);
$stock = Stock::create(['product_id' => $product->getKey(), 'warehouse_id' => $source->getKey(), 'quantity' => 100, 'quarantined_quantity' => 10]);
foreach ([['A', true, 30], ['B', false, 20]] as [$code, $active, $quantity]) {
    $bin = $source->storageLocations()->create(['code' => $code, 'name' => $code, 'kind' => 'shelf', 'active' => $active, 'max_weight_grams' => 100000]);
    $bin->placements()->create(['stock_id' => $stock->id, 'quantity' => $quantity, 'cargo_weight_grams' => 1000, 'pallet_slots' => 0]);
}
app(InventoryService::class)->receiveManual(['product_id' => $product->getKey(), 'warehouse_id' => $source->getKey(), 'user_id' => $actor->id, 'quantity' => 7], $key());
$intents = app(TransferIntentService::class);
$created = $intents->create($actor, ['operation_key' => $key(), 'product_id' => $product->getKey(), 'from_warehouse_id' => $source->getKey(), 'to_warehouse_id' => $target->getKey(), 'quantity' => 5]);
$intent = TransferIntent::findOrFail($created['intent']['id']);
$intents->approve($actor, $intent, ['operation_key' => $key(), 'version' => $intent->version]);
app(TransferStockReservationService::class)->reserve($actor, $intent, ['operation_key' => $key(), 'version' => $intent->refresh()->version]);
$tasks = app(WarehouseTransferTaskService::class);
$tasks->create($actor, $intent, ['operation_key' => $key(), 'version' => $intent->refresh()->version]);
$tasks->pick($actor, $intent, ['operation_key' => $key(), 'version' => $intent->refresh()->version,
    'quantity' => 2, 'source_allocations' => [['source_type' => 'unassigned', 'location_id' => null, 'quantity' => 2]],
    'unassigned_confirmation' => ['found' => true, 'description' => 'A kiadási területen ellenőrizve.']]);
echo json_encode(['product_id' => $product->getKey(), 'warehouse_id' => $source->getKey(), 'stock_id' => $stock->id, 'sku' => $sku], JSON_THROW_ON_ERROR);
