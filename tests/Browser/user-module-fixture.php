<?php
use App\Models\{User,Warehouse};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash};
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Kizárólag izolált böngészős tesztadatbázis módosítható.');
$data=DB::transaction(function(){
    $suffix=bin2hex(random_bytes(5));$w=Warehouse::create(['warehouse_name'=>'Nagy munkatárslista '.$suffix]);
    foreach(range(1,23) as $n){$u=User::forceCreate(['email_verified_at' => now(), 'name'=>'Hosszú nevű munkatárs '.str_pad((string)$n,2,'0',STR_PAD_LEFT).' '.$suffix,'email'=>'roster-'.$n.'-'.$suffix.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>'worker','password_change_required'=>false]);$u->addWarehouseMembership($w->getKey(),['requester']);}
    return ['warehouse'=>$w->getKey(),'name'=>$w->warehouse_name];
});echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
