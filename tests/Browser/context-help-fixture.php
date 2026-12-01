<?php

use App\Models\{Category, Product, Stock, TransferIntent, User, Warehouse, WarehouseLocation};
use App\Services\{InventoryService, TransferIntentService, TransferStockReservationService, WarehouseTransferTaskService};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/environment.php'; require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php'; $app->useStoragePath($runtime.'/storage'); $app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database)) throw new RuntimeException('Csak az elkülönített böngészős adatbázis módosítható.');
if (in_array($argv[1] ?? '',['overload','restore'],true)) {
    $bin=WarehouseLocation::whereKey((int)($argv[2]??0))->where('code','SUGO-BIN')->sole();
    $bin->update(['max_weight_grams'=>$argv[1]==='overload'?10000:30000]); echo '{}'; exit;
}
$actor=User::where('email','warehouse-admin@example.test')->sole(); $uuid=fn()=>(string)Str::uuid();
$category=Category::create(['category_name'=>'Súgó diagram '.Str::random(6)]);
$children=[];
foreach (range(1,20) as $n) $children[]=Category::create(['category_name'=>'Hosszú kategórianév '.$n.' '.str_repeat('Árvíztűrő ',4), 'parent_id'=>$category->getKey()])->getKey();
$warehouse=Warehouse::create(['warehouse_name'=>'Súgó központ '.Str::random(6)]);
$target=Warehouse::create(['warehouse_name'=>'Súgó cél '.Str::random(6)]);
$product=Product::create(['category_id'=>$category->getKey(),'product_name'=>'Százalékpróba','sku'=>'HELP-'.Str::random(10),'price'=>'0.29']);
$stock=Stock::create(['warehouse_id'=>$warehouse->getKey(),'product_id'=>$product->getKey(),'quantity'=>3609,'quarantined_quantity'=>63]);
$bin=$warehouse->storageLocations()->create(['code'=>'SUGO-BIN','name'=>'Aránypróba','kind'=>'pallet','max_weight_grams'=>30000,'max_pallet_slots'=>2]);
$bin->placements()->create(['stock_id'=>$stock->id,'quantity'=>794,'cargo_weight_grams'=>13000,'pallet_slots'=>1]);
app(InventoryService::class)->receiveManual(['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'user_id'=>$actor->id,'quantity'=>1],$uuid());
$service=app(TransferIntentService::class);
$created=$service->create($actor,['operation_key'=>$uuid(),'product_id'=>$product->getKey(),'from_warehouse_id'=>$warehouse->getKey(),'to_warehouse_id'=>$target->getKey(),'quantity'=>320]);
$intent=TransferIntent::findOrFail($created['intent']['id']);
$service->approve($actor,$intent,['operation_key'=>$uuid(),'version'=>$intent->version]);
app(TransferStockReservationService::class)->reserve($actor,$intent,['operation_key'=>$uuid(),'version'=>$intent->refresh()->version]);
$tasks=app(WarehouseTransferTaskService::class);
$tasks->create($actor,$intent,['operation_key'=>$uuid(),'version'=>$intent->refresh()->version]);
$tasks->pick($actor,$intent,['operation_key'=>$uuid(),'version'=>$intent->refresh()->version,'quantity'=>320,
    'source_allocations'=>[['source_type'=>'unassigned','location_id'=>null,'quantity'=>320]],
    'unassigned_confirmation'=>['found'=>true,'description'=>'Kiadási területen ellenőrizve.']]);
echo json_encode(['warehouse'=>$warehouse->getKey(),'category'=>$category->getKey(),'bin'=>$bin->id,'children'=>$children],JSON_THROW_ON_ERROR);
