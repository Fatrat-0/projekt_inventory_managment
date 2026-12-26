<?php
use App\Models\{User,Warehouse};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash};
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Kizárólag izolált böngészős tesztadatbázis módosítható.');
$data=DB::transaction(function(){
 $token=bin2hex(random_bytes(5));$make=fn($role,$name,$extra=[])=>User::forceCreate($extra+['email_verified_at' => now(), 'name'=>$name.' '.$token,'email'=>'access-'.$name.'-'.$token.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>$role,'password_change_required'=>false]);
 $admin=$make('admin','admin');$multi=$make('manager','multi');$bare=$make('worker','bare');$pending=$make('worker','pending',['password_change_required'=>true]);$inactive=$make('worker','inactive',['deactivated_at'=>now()]);
 $one=Warehouse::create(['warehouse_name'=>'Hozzáférési próba hosszú raktárnév '.str_repeat('ő',55).' '.$token]);$two=Warehouse::create(['warehouse_name'=>'Hozzáférési próba második '.$token]);$empty=Warehouse::create(['warehouse_name'=>'Hozzáférési próba tag nélkül '.$token]);
 $multi->addWarehouseMembership($one->getKey(),['dispatch_operator','receiving_operator']);$multi->addWarehouseMembership($two->getKey(),['supervisor','dispatch_operator']);$pending->addWarehouseMembership($one->getKey(),['supervisor']);$inactive->addWarehouseMembership($one->getKey(),['supervisor']);$admin->addWarehouseMembership($one->getKey(),['supervisor']);
 return ['token'=>$token,'admin'=>$admin->email,'adminId'=>$admin->id,'worker'=>$bare->email,'multi'=>$multi->id,'bare'=>$bare->id,'pending'=>$pending->id,'inactive'=>$inactive->id,'one'=>$one->getKey(),'two'=>$two->getKey(),'empty'=>$empty->getKey(),'secretEmail'=>$multi->email];
});echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
