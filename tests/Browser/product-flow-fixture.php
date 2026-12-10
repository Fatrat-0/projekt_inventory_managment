<?php

use App\Models\{Category, Product, Stock, User, Warehouse, InventoryMovement};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Csak az elkülönített böngészős tesztadatbázis módosítható.');
$data=DB::transaction(function(){
    $token=bin2hex(random_bytes(5));$actor=User::where('role','admin')->firstOrFail();
    $category=Category::create(['category_name'=>'Forgalmi próba '.$token]);$warehouse=Warehouse::create(['warehouse_name'=>'Forgalmi próba '.$token]);
    $product=Product::create(['product_name'=>'Forgalmi próba '.$token,'sku'=>'FLOW-'.$token,'price'=>100,'category_id'=>$category->getKey()]);
    Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'quantity'=>100]);
    $attributes=['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'user_id'=>$actor->id,'created_at'=>'2026-03-29 12:00:00'];
    InventoryMovement::forceCreate($attributes+['type'=>'in','quantity'=>1000000000]);
    $out=InventoryMovement::forceCreate($attributes+['type'=>'out','quantity'=>2]);
    InventoryMovement::forceCreate($attributes+['type'=>'in','quantity'=>5,'return_of_id'=>$out->id]);
    InventoryMovement::forceCreate($attributes+['type'=>'out','quantity'=>1,'return_of_id'=>$out->id]);
    InventoryMovement::forceCreate($attributes+['type'=>'out','quantity'=>3,'scrap_of_id'=>$out->id]);
    return ['product'=>$product->getKey()];
});
echo json_encode($data,JSON_THROW_ON_ERROR);
