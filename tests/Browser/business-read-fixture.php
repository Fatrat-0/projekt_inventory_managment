<?php
use App\Models\{User,Warehouse,Product,Category,Stock,InventoryMovement,Partner};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash};
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Only isolated browser data is allowed.');
if(($argv[1]??'')==='revoke') {
    $actor=User::findOrFail((int)$argv[2]);$actor->warehouseMemberships()->delete();$actor->forceFill(['role'=>'worker'])->save();echo 'REVOKED';exit;
}
$token=bin2hex(random_bytes(5));$users=[];
$home=Warehouse::create(['warehouse_name'=>'Olvasási saját '.$token]);$foreign=Warehouse::create(['warehouse_name'=>'TILTOTT-RAKTAR-'.$token]);
foreach(['worker'=>['worker',['supervisor']],'manager'=>['manager',['requester']],'noLocal'=>['worker',[]],'managerNoLocal'=>['manager',[]]] as $key=>[$role,$roles]) {
 $actor=User::factory()->create(['email'=>'read-'.$key.'-'.$token.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>$role]);if($roles)$actor->addWarehouseMembership($home->getKey(),$roles);$users[$key]=['id'=>$actor->id,'email'=>$actor->email];
}
$category=Category::create(['category_name'=>'Olvasási próba '.$token]);
$product=Product::create(['product_name'=>'Olvasási termék '.$token,'sku'=>'READ-'.$token,'price'=>'531927.42','category_id'=>$category->getKey()]);
foreach([[$home,11],[$foreign,7731]] as [$w,$quantity])Stock::create(['warehouse_id'=>$w->getKey(),'product_id'=>$product->getKey(),'quantity'=>$quantity]);
$partner=Partner::create(['name'=>'Olvasási partner '.$token,'type'=>'both','email'=>'titkos-'.$token.'@example.test']);
echo json_encode(['users'=>$users,'home'=>$home->getKey(),'homeName'=>$home->warehouse_name,'foreign'=>$foreign->getKey(),'foreignName'=>$foreign->warehouse_name,'product'=>$product->getKey(),'sku'=>$product->sku,'partner'=>$partner->id],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
