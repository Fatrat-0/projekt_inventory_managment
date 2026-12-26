<?php

use App\Models\{Category,InventoryMovement,Partner,Product,Stock,User,Warehouse};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash};

require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Csak az elkülönített böngészős tesztadatbázis módosítható.');
$data=DB::transaction(function(){
    $token=bin2hex(random_bytes(5));$admin=User::forceCreate(['email_verified_at' => now(), 'name'=>'Partnerpróba admin','email'=>'partner-admin-'.$token.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>'admin']);
    $worker=User::forceCreate(['email_verified_at' => now(), 'name'=>'Partnerpróba raktáros','email'=>'partner-worker-'.$token.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>'worker']);
    $warehouse=Warehouse::create(['warehouse_name'=>'Partnerpróba saját '.$token]);$secret=Warehouse::create(['warehouse_name'=>'Partnerpróba idegen '.$token]);$worker->addWarehouseMembership($warehouse->getKey(),['requester']);
    $manager=User::factory()->create(['role'=>'manager','email'=>'partner-manager-'.$token.'@example.test','password'=>Hash::make('browser-test-password')]);$manager->addWarehouseMembership($warehouse->getKey(),['requester']);
    $category=Category::create(['category_name'=>'Partnerpróba '.$token]);$product=Product::create(['product_name'=>'Partnerpróba termék '.$token,'sku'=>'PA-'.$token,'price'=>100,'category_id'=>$category->getKey()]);Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'quantity'=>100]);
    $partner=Partner::create(['name'=>'Partnerpróba hosszú partnernév '.str_repeat('ő',50).' '.$token,'type'=>'both','email'=>'private-partner-'.$token.'@example.test','phone'=>'private-phone-'.$token]);
    $sameName=Partner::create(['name'=>$partner->name,'type'=>'both']);
    $attributes=['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'partner_id'=>$partner->id,'user_id'=>$admin->id,'created_at'=>'2026-03-29 12:00:00'];
    InventoryMovement::forceCreate($attributes+['type'=>'in','quantity'=>15]);$out=InventoryMovement::forceCreate($attributes+['type'=>'out','quantity'=>7]);InventoryMovement::forceCreate($attributes+['type'=>'in','quantity'=>2,'return_of_id'=>$out->id]);
    InventoryMovement::forceCreate(array_replace($attributes,['type'=>'out','quantity'=>999,'warehouse_id'=>$secret->getKey(),'created_at'=>'2026-03-30 12:00:00']));
    InventoryMovement::forceCreate(array_replace($attributes,['type'=>'in','quantity'=>9,'partner_id'=>null,'partner_name'=>$partner->name]));
    return ['admin'=>$admin->email,'worker'=>$worker->email,'manager'=>$manager->email,'partner'=>$partner->id,'sameName'=>$sameName->id,'name'=>$partner->name,'privateEmail'=>$partner->email,'privatePhone'=>$partner->phone,'warehouse'=>$warehouse->getKey(),'secret'=>$secret->getKey(),'product'=>$product->getKey(),'category'=>$category->getKey()];
});
echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
