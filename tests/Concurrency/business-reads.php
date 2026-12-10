<?php
// This runner creates and drops only its own random local MySQL database.
use App\Models\{User,Warehouse};
use App\Support\BusinessReadAccess;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Artisan};
use Symfony\Component\Process\Process;
require dirname(__DIR__,2).'/vendor/autoload.php';$app=require dirname(__DIR__,2).'/bootstrap/app.php';$app->make(Kernel::class)->bootstrap();
if($app->configurationIsCached())throw new RuntimeException('Cached configuration is forbidden.');
function useReadDatabase(string $database): void {
 if(!preg_match('/\Ainventory_read_test_[a-f0-9]{16}\z/',$database))throw new RuntimeException('Invalid disposable database.');
 $cfg=config('database.connections.mysql');$cfg['database']=$database;$cfg['url']=null;
 config(['database.connections.read_test'=>$cfg,'database.default'=>'read_test']);DB::purge('read_test');
}
function readAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function readBarrier(string $file):void{$until=microtime(true)+25;while(!is_file($file)){if(microtime(true)>$until)throw new RuntimeException('Barrier timed out.');usleep(10000);}}
if(($argv[1]??'')==='worker') {
 useReadDatabase($argv[2]);$job=json_decode(base64_decode($argv[3]),true,flags:JSON_THROW_ON_ERROR);
 DB::beginTransaction();$actor=User::findOrFail($job['actor']);$actor->warehouseMemberships()->get(); // establish an old repeatable-read snapshot
 file_put_contents($job['barrier'].'/ready','1');readBarrier($job['barrier'].'/go');
 try{$read=BusinessReadAccess::capture($actor);echo json_encode(['values'=>$read->values(),'local'=>$read->warehouseIds(),'analysis'=>$read->analysisIds()],JSON_THROW_ON_ERROR);}
 catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){readAssert($e->getStatusCode()===403,'Unexpected denial');echo 'REJECTED';}
 finally{DB::rollBack();}exit;
}
$cfg=config('database.connections.mysql');readAssert(in_array($cfg['host'],['127.0.0.1','localhost','::1'],true),'Only local MySQL is allowed.');
$database='inventory_read_test_'.bin2hex(random_bytes(8));$cfg['database']=null;$cfg['url']=null;config(['database.connections.read_admin'=>$cfg]);$admin=DB::connection('read_admin');$created=false;$exit=1;
try {
 $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$created=true;useReadDatabase($database);Artisan::call('migrate',['--database'=>'read_test','--force'=>true]);
 foreach(['demote','partial','remove','inactive','version','password'] as $change) {
  $actor=User::factory()->create(['role'=>'manager']);$warehouse=Warehouse::create(['warehouse_name'=>$change]);$membership=$actor->addWarehouseMembership($warehouse->getKey(),['supervisor','receiving_operator']);
  $barrier=sys_get_temp_dir().'/inventory-read-'.bin2hex(random_bytes(12));mkdir($barrier);$job=['actor'=>$actor->id,'barrier'=>$barrier];
  $process=new Process([PHP_BINARY,__FILE__,'worker',$database,base64_encode(json_encode($job,JSON_THROW_ON_ERROR))],base_path());$process->setTimeout(40);
  try {
   $process->start();readBarrier($barrier.'/ready');
   if($change==='partial'){$actor->update(['role'=>'worker']);$membership->syncRoles(['receiving_operator']);}
   elseif($change==='remove')$membership->delete();
   else User::whereKey($actor->id)->update(match($change){'demote'=>['role'=>'worker'],'inactive'=>['deactivated_at'=>now()],'version'=>['access_version'=>$actor->access_version+1],'password'=>['password_change_required'=>true]});
   file_put_contents($barrier.'/go','1');$process->wait();readAssert($process->isSuccessful(),$change.': '.$process->getErrorOutput());$output=trim($process->getOutput());
   if(in_array($change,['inactive','version','password'],true))readAssert($output==='REJECTED',$change.': stale actor was accepted');
   else{$data=json_decode($output,true,flags:JSON_THROW_ON_ERROR);readAssert($data['values']===($change==='remove'),'Financial permission is stale');readAssert($data['local']===($change==='remove'?[]:[$warehouse->getKey()]),'Membership read is stale');if($change==='partial')readAssert($data['analysis']===[],'Revoked supervisor remains active');}
   echo 'PASS fresh read after '.$change.' (old MySQL snapshot)'.PHP_EOL;
  }finally{if($process->isRunning())$process->stop();foreach(['ready','go'] as $name)if(is_file($barrier.'/'.$name))unlink($barrier.'/'.$name);rmdir($barrier);}
 }
 $exit=0;
}catch(Throwable $e){fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL);}
finally{DB::disconnect('read_test');if($created){$admin->statement("DROP DATABASE `{$database}`");echo 'Isolated read database removed.'.PHP_EOL;}}
exit($exit);
