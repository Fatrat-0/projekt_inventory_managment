<?php
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash};
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached()||DB::getDriverName()!=='sqlite'||realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Kizárólag izolált böngészős tesztadatbázis használható.');
$users=[];$token=bin2hex(random_bytes(5));
foreach(['admin','manager','worker'] as $role)foreach(['short','long'] as $length){
 $email='topbar-'.$role.'-'.$length.'-'.$token.'@example.test';$u=User::factory()->create(['role'=>$role,'name'=>$length==='short'?'Teszt Elek':str_repeat('Hosszú felhasználónév ',10),'email'=>$email,'password'=>Hash::make('browser-test-password')]);
 $u->addWarehouseMembership(1,['supervisor']);$u->addWarehouseMembership(2,['supervisor']);$users[$role][$length]=$email;
}
echo json_encode($users,JSON_THROW_ON_ERROR);
