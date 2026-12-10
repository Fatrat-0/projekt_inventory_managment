<?php
use App\Models\{User,Product,Category,Stock,Warehouse};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash};
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached()||DB::getDriverName()!=='sqlite'||realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Only isolated browser data is allowed.');
if(($argv[1]??'')==='revoke'){
    $actor=User::findOrFail((int)$argv[2]);$actor->warehouseMemberships()->delete();$actor->forceFill(['access_version'=>$actor->access_version+1])->save();echo 'REVOKED';exit;
}
$token=bin2hex(random_bytes(5));$actor=User::factory()->create(['role'=>'manager','name'=>str_repeat('Hosszú felhasználónév ',10),'email'=>'nav-pdf-'.$token.'@example.test','password'=>Hash::make('browser-test-password')]);
$actor->addWarehouseMembership(1,['supervisor']);$category=Category::create(['category_name'=>'PDF-STATE-'.$token]);
for($i=1;$i<=35;$i++){
    $p=Product::create(['category_id'=>$category->getKey(),'product_name'=>'PDF-STATE-'.$token.' '.str_pad((string)$i,2,'0',STR_PAD_LEFT),'sku'=>'PDF-'.$token.'-'.$i,'price'=>10]);
    Stock::create(['warehouse_id'=>1,'product_id'=>$p->getKey(),'quantity'=>$i]);
}
echo json_encode(['actor'=>$actor->id,'email'=>$actor->email,'search'=>'PDF-STATE-'.$token],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
