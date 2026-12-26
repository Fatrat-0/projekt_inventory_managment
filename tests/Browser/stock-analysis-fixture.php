<?php

use App\Models\{Category, Product, Stock, User, Warehouse};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB, Hash};

require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php'; $app->useStoragePath($runtime.'/storage'); $app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database)) throw new RuntimeException('A próba csak az elkülönített böngészős adatbázison futhat.');

$data=DB::transaction(function(){
    $token=bin2hex(random_bytes(5));
    $admin=User::forceCreate(['email_verified_at' => now(), 'name'=>'Elemzési admin','email'=>'analysis-'.$token.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>'admin']);
    $worker=User::forceCreate(['email_verified_at' => now(), 'name'=>'Helyi átvevő','email'=>'analysis-worker-'.$token.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>'worker']);
    $root=Category::forceCreate(['category_id'=>(int)Category::max('category_id')+1000,'category_name'=>'Elemzési ág '.$token,'default_item_min_stock'=>50]);
    $child=Category::forceCreate(['category_id'=>$root->getKey()+1000,'category_name'=>'Elemzési gyermek '.$token,'parent_id'=>$root->getKey(),'default_item_min_stock'=>20]);
    $source=Warehouse::create(['warehouse_name'=>'Elemzési forrás '.$token]); $target=Warehouse::create(['warehouse_name'=>'Elemzési cél '.$token]); $secret=Warehouse::create(['warehouse_name'=>'Rejtett elemzési raktár '.$token]);
    $worker->addWarehouseMembership($target->getKey(),['receiving_operator']);
    $manager=User::factory()->create(['role'=>'manager','email'=>'analysis-manager-'.$token.'@example.test','password'=>Hash::make('browser-test-password')]);
    $manager->addWarehouseMembership($target->getKey(),['receiving_operator']);
    $product=Product::create(['product_name'=>'Elemzési fúrógép '.$token,'sku'=>'ANALYSIS-'.$token,'price'=>'0.29','category_id'=>$child->getKey()]);
    $stock=Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$target->getKey(),'quantity'=>2,'min_quantity'=>10]);
    Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$source->getKey(),'quantity'=>100,'min_quantity'=>10]);
    $hiddenProduct=Product::create(['product_name'=>'Titkos termék '.$token,'sku'=>'SECRET-'.$token,'price'=>999,'category_id'=>$child->getKey()]);
    Stock::create(['product_id'=>$hiddenProduct->getKey(),'warehouse_id'=>$secret->getKey(),'quantity'=>1000]);
    for($n=0;$n<13;$n++){
        $p=Product::create(['product_name'=>'Hosszú magyar készlethiányos terméknév '.str_repeat('ő',30).' '.sprintf('%02d',$n),'sku'=>'ROW-'.$token.'-'.$n,'price'=>1,'category_id'=>$child->getKey()]);
        Stock::create(['product_id'=>$p->getKey(),'warehouse_id'=>$target->getKey(),'quantity'=>$n,'min_quantity'=>100]);
    }
    return ['admin'=>$admin->email,'worker'=>$worker->email,'manager'=>$manager->email,'source'=>$source->getKey(),'sourceName'=>$source->warehouse_name,'target'=>$target->getKey(),'targetName'=>$target->warehouse_name,'secret'=>$secret->getKey(),'secretName'=>$secret->warehouse_name,'hiddenProduct'=>$hiddenProduct->getKey(),'hiddenName'=>$hiddenProduct->product_name,'product'=>$product->getKey(),'name'=>$product->product_name,'sku'=>$product->sku,'root'=>$root->getKey(),'child'=>$child->getKey(),'stock'=>$stock->id];
});
echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
