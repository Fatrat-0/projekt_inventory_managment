<?php
use App\Models\{User,Warehouse,Vehicle,Category,Shipment};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Hash};
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached() || DB::getDriverName()!=='sqlite' || realpath(DB::connection()->getDatabaseName())!==realpath($database))throw new RuntimeException('Only isolated browser data is allowed.');
if(($argv[1]??'')==='revoke') {
    $actor=User::findOrFail((int)$argv[2]);$actor->warehouseMemberships()->delete();$actor->forceFill(['role'=>'worker'])->save();echo 'REVOKED';exit;
}
$token=bin2hex(random_bytes(5));$users=[];
$home=Warehouse::create(['warehouse_name'=>'Vezetői saját '.$token]);$foreign=Warehouse::create(['warehouse_name'=>'TILTOTT-VEZETOI-'.$token]);
foreach(['admin'=>['admin',[]],'manager'=>['manager',[]],'supervisor'=>['manager',['supervisor']],'worker'=>['worker',['supervisor']],'noLocal'=>['worker',[]]] as $key=>[$role,$roles]) {
    $actor=User::factory()->create(['name'=>'Vezetői '.$key.' '.$token,'email'=>'lead-'.$key.'-'.$token.'@example.test','password'=>Hash::make('browser-test-password'),'role'=>$role]);
    if($roles)$actor->addWarehouseMembership($home->getKey(),$roles);
    $users[$key]=['id'=>$actor->id,'email'=>$actor->email,'name'=>$actor->name];
}
$member=User::factory()->create(['name'=>'Közös operátor '.$token,'role'=>'worker']);$member->addWarehouseMembership($home->getKey(),['dispatch_operator','receiving_operator']);$member->addWarehouseMembership($foreign->getKey(),['supervisor']);
User::factory()->create(['name'=>'Nem használható '.$token,'role'=>'worker','password_change_required'=>true])->addWarehouseMembership($home->getKey(),['supervisor']);
$vehicle=Vehicle::create(['name'=>'Vezetői jármű '.$token,'registration_number'=>'LEAD-'.strtoupper($token),'payload_capacity_grams'=>1000000,'pallet_slots_capacity'=>4]);
$shipment=Shipment::create(['origin_warehouse_id'=>$foreign->getKey(),'user_id'=>$users['admin']['id'],'vehicle_id'=>$vehicle->id,'planning_mode'=>Shipment::MODE_TRANSFER_INTENT,'reference'=>'TILTOTT-FUVAR-'.$token,'status'=>'draft']);
$rootCategory=Category::create(['category_name'=>'Vezetői fő '.$token,'aggregate_min_stock'=>987654]);$category=Category::create(['category_name'=>'Vezetői alkategória '.$token,'parent_id'=>$rootCategory->getKey()]);
echo json_encode(['users'=>$users,'home'=>$home->getKey(),'homeName'=>$home->warehouse_name,'foreign'=>$foreign->getKey(),'foreignName'=>$foreign->warehouse_name,'member'=>$member->name,'privateEmail'=>$member->email,'vehicle'=>$vehicle->registrySnapshot(),'category'=>$category->category_name,'categoryId'=>$category->getKey()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
