<?php
require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing') || config('database.default')!=='sqlite' || realpath(config('database.connections.sqlite.database'))!==realpath($database))throw new RuntimeException('Izolált tesztkörnyezet szükséges.');
if(($argv[1]??'')==='inspect'){
    $user=App\Models\User::findOrFail((int)($argv[2]??0));
    echo json_encode(['role'=>$user->role,'version'=>$user->lock_version,'memberships'=>$user->warehouseMemberships()->with('roleAssignments')->orderBy('warehouse_id')->get()->map(fn($m)=>['id'=>$m->warehouse_id,'roles'=>$m->roleCodes()])->all()]);exit;
}
if(($argv[1]??'')!=='seed')throw new RuntimeException('Ismeretlen próbafolyamat.');
$suffix=bin2hex(random_bytes(4));$warehouses=[];
for($i=1;$i<=12;$i++){
    $warehouse=App\Models\Warehouse::create(['warehouse_name'=>'Mátrix próbaraktár '.$i.' '.$suffix.' – hosszú nevű regionális raktár és kihelyezett logisztikai részleg']);
    $warehouses[]=['id'=>$warehouse->getKey(),'name'=>$warehouse->warehouse_name];
}
$target=App\Models\User::factory()->create(['name'=>'Mátrix próbafiók '.$suffix,'password'=>Illuminate\Support\Facades\Hash::make('browser-test-password')]);
$target->addWarehouseMembership($warehouses[0]['id'],['requester']);$target->addWarehouseMembership($warehouses[1]['id'],['supervisor']);
$manager=App\Models\User::factory()->create(['role'=>'manager','password'=>Illuminate\Support\Facades\Hash::make('browser-test-password')]);$manager->addWarehouseMembership($warehouses[0]['id'],['supervisor']);
echo json_encode(['warehouses'=>$warehouses,'target'=>$target->id,'manager'=>$manager->email],JSON_UNESCAPED_UNICODE);
