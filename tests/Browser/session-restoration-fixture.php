<?php
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(\Illuminate\Support\Facades\DB::getDriverName()!=='sqlite' || realpath(\Illuminate\Support\Facades\DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Only isolated browser database.');
$op=$argv[1]??'';$user=\App\Models\User::where('email','warehouse-admin@example.test')->firstOrFail();
if($op==='reset')$user->forceFill(['deactivated_at'=>null,'password_change_required'=>false,'role'=>'admin','access_version'=>0])->save();
elseif(in_array($op,['expire','missing'],true))foreach(glob($runtime.'/storage/framework/sessions/*') as $file){if(!is_file($file)||dirname(realpath($file))!==realpath($runtime.'/storage/framework/sessions'))throw new RuntimeException('Unsafe session path');if($op==='expire')touch($file,time()-86400);else unlink($file);}
elseif($op==='version')$user->forceFill(['access_version'=>$user->access_version+1,'remember_token'=>null])->save();
elseif($op==='inactive')$user->forceFill(['deactivated_at'=>now(),'remember_token'=>null])->save();
elseif($op==='pending')$user->forceFill(['password_change_required'=>true])->save();
elseif($op==='token')$user->forceFill(['remember_token'=>null])->save();
else throw new RuntimeException('Unknown test operation');
echo 'OK';
