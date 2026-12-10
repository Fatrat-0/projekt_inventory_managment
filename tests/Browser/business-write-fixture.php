<?php
use App\Models\{User,Warehouse,Product,Category,Stock,InventoryMovement,Partner};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash};
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Only isolated browser data is allowed.');
$data=DB::transaction(function(){
    $token=bin2hex(random_bytes(5));$home=Warehouse::create(['warehouse_name'=>'Írási saját '.$token]);$foreign=Warehouse::create(['warehouse_name'=>'Írási idegen '.$token]);
    $users=[];
    foreach(['manager'=>['manager',['requester']],'managerS'=>['manager',['supervisor']],'workerS'=>['worker',['supervisor']],'receiver'=>['worker',['receiving_operator']],'picker'=>['worker',['dispatch_operator']]] as $key=>[$role,$roles]){
        $u=User::factory()->create(['email'=>'write-'.$key.'-'.$token.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>$role]);
        if($roles)$u->addWarehouseMembership($home->getKey(),$roles);$users[$key]=$u->email;
    }
    $cat=Category::create(['category_name'=>'Írási próba '.$token]);$product=Product::create(['product_name'=>'Írási termék '.$token,'sku'=>'WRITE-'.$token,'category_id'=>$cat->getKey(),'price'=>100]);
    Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$home->getKey(),'quantity'=>10,'quarantined_quantity'=>2]);
    Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$foreign->getKey(),'quantity'=>10]);
    $actor=User::where('email',$users['workerS'])->sole();
    $base=['product_id'=>$product->getKey(),'warehouse_id'=>$home->getKey(),'user_id'=>$actor->id,'quantity'=>2,'stock_before'=>12,'stock_after'=>10];
    $partner=Partner::create(['name'=>'Olvasható partner '.$token,'type'=>'customer']);
    $original=InventoryMovement::create($base+['type'=>'out','partner_id'=>$partner->id,'partner_name'=>$partner->name]);$return=InventoryMovement::create($base+['type'=>'in','return_of_id'=>$original->id,'quarantined_quantity'=>2]);
    return ['users'=>$users,'home'=>$home->getKey(),'homeName'=>$home->warehouse_name,'foreign'=>$foreign->getKey(),'foreignName'=>$foreign->warehouse_name,'product'=>$product->getKey(),'sku'=>$product->sku,'return'=>$return->id,'original'=>$original->id,'partner'=>$partner->id,'partnerName'=>$partner->name];
});echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
