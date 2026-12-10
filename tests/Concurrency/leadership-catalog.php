<?php
// This runner never connects to the business database: only its own random local MySQL database.
use App\Models\{Shipment, User, Vehicle, Warehouse};
use App\Services\{ShipmentPlanningService, VehicleRegistry};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB, Artisan};
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
require dirname(__DIR__,2).'/vendor/autoload.php';$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached())throw new RuntimeException('Cached configuration is forbidden.');
function leadershipDatabase(string $database): void {
    if(!preg_match('/\Ainventory_lead_test_[a-f0-9]{16}\z/',$database))throw new RuntimeException('Invalid disposable database.');
    $cfg=config('database.connections.mysql');$cfg['database']=$database;$cfg['url']=null;
    config(['database.connections.lead_test'=>$cfg,'database.default'=>'lead_test']);DB::purge('lead_test');
}
function leadAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function leadBarrier(string $file):void{$until=microtime(true)+25;while(!is_file($file)){if(microtime(true)>$until)throw new RuntimeException('Barrier timed out.');usleep(10000);}}
if(($argv[1]??'')==='worker') {
    leadershipDatabase($argv[2]);$job=json_decode(base64_decode($argv[3]),true,flags:JSON_THROW_ON_ERROR);
    DB::beginTransaction();$actor=User::findOrFail($job['actor']);$vehicle=Vehicle::findOrFail($job['vehicle']); // old MySQL snapshot and stale models
    file_put_contents($job['barrier'].'/ready','1');leadBarrier($job['barrier'].'/go');
    try {
        if($job['kind']==='select') app(ShipmentPlanningService::class)->selectVehicle($actor,Shipment::findOrFail($job['shipment']),$job['command']);
        else app(VehicleRegistry::class)->save($actor,$job['command'],$vehicle);
        DB::commit();echo 'COMMITTED';
    }catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){DB::rollBack();leadAssert($e->getStatusCode()===403,'Unexpected HTTP denial');echo 'REJECTED';}
    catch(\Illuminate\Validation\ValidationException $e){DB::rollBack();leadAssert(isset($e->errors()['vehicle_id']),'Unexpected validation denial');echo 'VEHICLE_REJECTED';}
    exit;
}
$cfg=config('database.connections.mysql');leadAssert(in_array($cfg['host'],['127.0.0.1','localhost','::1'],true),'Only local MySQL is allowed.');
$database='inventory_lead_test_'.bin2hex(random_bytes(8));$cfg['database']=null;$cfg['url']=null;config(['database.connections.lead_admin'=>$cfg]);$admin=DB::connection('lead_admin');$created=false;$exit=1;
try {
    $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$created=true;leadershipDatabase($database);Artisan::call('migrate',['--database'=>'lead_test','--force'=>true]);
    foreach(['demote','inactive','version','password','replay','committed','selection-inactive','selection-version','selection-before-inactive'] as $change) {
        $actor=User::factory()->create(['role'=>'manager']);$vehicle=Vehicle::create(['name'=>'Megőrzött jármű','registration_number'=>strtoupper(bin2hex(random_bytes(5)))]);
        $body=['operation_key'=>(string)Str::uuid(),'version'=>1,'name'=>'Jogszerű módosítás'];$expected='REJECTED';
        $job=['kind'=>'edit','actor'=>$actor->id,'vehicle'=>$vehicle->id,'command'=>$body];$shipment=null;
        if(str_starts_with($change,'selection-')) {
            $warehouse=Warehouse::create(['warehouse_name'=>$change]);$actor->addWarehouseMembership($warehouse->getKey(),['supervisor']);
            $shipment=Shipment::create(['origin_warehouse_id'=>$warehouse->getKey(),'user_id'=>$actor->id,'status'=>'draft','planning_mode'=>Shipment::MODE_TRANSFER_INTENT,'reference'=>$change]);
            $job['kind']='select';$job['shipment']=$shipment->id;$job['command']=['operation_key'=>(string)Str::uuid(),'version'=>1,'vehicle_id'=>$vehicle->id,'vehicle_version'=>1];$expected='VEHICLE_REJECTED';
        }
        if(in_array($change,['replay','committed'],true)) app(VehicleRegistry::class)->save($actor,$body,$vehicle);
        if($change==='committed'){$expected='COMMITTED';$job['command']=['operation_key'=>(string)Str::uuid(),'version'=>2,'name'=>'Második jogszerű módosítás'];}
        if($change==='selection-before-inactive')$expected='COMMITTED';
        $before=DB::table('vehicle_operations')->count();$barrier=sys_get_temp_dir().'/inventory-lead-'.bin2hex(random_bytes(12));mkdir($barrier);$job['barrier']=$barrier;
        $process=new Process([PHP_BINARY,__FILE__,'worker',$database,base64_encode(json_encode($job,JSON_THROW_ON_ERROR))],base_path());$process->setTimeout(40);
        try {
            $process->start();leadBarrier($barrier.'/ready');
            if(in_array($change,['demote','replay','inactive','version','password'],true)) User::whereKey($actor->id)->update(match($change){'demote','replay'=>['role'=>'worker'],'inactive'=>['deactivated_at'=>now()],'version'=>['access_version'=>$actor->access_version+1],default=>['password_change_required'=>true]});
            if($change==='selection-inactive')app(VehicleRegistry::class)->save($actor,['operation_key'=>(string)Str::uuid(),'version'=>1,'active'=>false,'inactivation_reason'=>'Szerviz'],$vehicle);
            if($change==='selection-version')app(VehicleRegistry::class)->save($actor,['operation_key'=>(string)Str::uuid(),'version'=>1,'payload_capacity_kg'=>1],$vehicle);
            file_put_contents($barrier.'/go','1');$process->wait();leadAssert($process->isSuccessful(),$change.': '.$process->getErrorOutput());leadAssert(trim($process->getOutput())===$expected,$change.': '.$process->getOutput());
            if($expected==='REJECTED')leadAssert(DB::table('vehicle_operations')->count()===$before,'Denied write changed audit history.');
            if($expected==='VEHICLE_REJECTED')leadAssert($shipment->fresh()->vehicle_id===null,'Inactive/stale vehicle was assigned.');
            if($change==='committed') {User::whereKey($actor->id)->update(['role'=>'worker']);leadAssert($vehicle->fresh()->name==='Második jogszerű módosítás','Later demotion erased committed write.');leadAssert(DB::table('vehicle_operations')->count()===$before+1,'Committed history lost.');}
            if($change==='selection-before-inactive') {app(VehicleRegistry::class)->save($actor,['operation_key'=>(string)Str::uuid(),'version'=>1,'active'=>false,'inactivation_reason'=>'Szerviz'],$vehicle);leadAssert($shipment->fresh()->vehicle_id===$vehicle->id,'Historical vehicle association lost.');leadAssert(!$vehicle->fresh()->active,'Inactivation failed.');}
            leadAssert(DB::table('stocks')->count()===0&&DB::table('shipment_dispatches')->count()===0,'Planning or fleet management booked stock.');
            echo 'PASS '.$change.' (old MySQL snapshot)'.PHP_EOL;
        }finally{if($process->isRunning())$process->stop();foreach(['ready','go'] as $name)if(is_file($barrier.'/'.$name))unlink($barrier.'/'.$name);rmdir($barrier);}
    }
    $exit=0;
}catch(Throwable $e){fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL);}
finally{DB::disconnect('lead_test');if($created){$admin->statement("DROP DATABASE `{$database}`");echo 'Isolated leadership database removed.'.PHP_EOL;}}
exit($exit);
