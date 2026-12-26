<?php
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing') || config('database.default')!=='sqlite' || config('database.connections.sqlite.database')!==':memory:')throw new RuntimeException('Izolalt meresi kornyezet szukseges.');
$before=memory_get_usage();$start=hrtime(true);$list=app(App\Support\PasswordBlocklist::class);$count=$list->readiness();$initial=(hrtime(true)-$start)/1e6;$heap=memory_get_usage()-$before;
$values=['normal'=>'egy sajat hosszabb kerti jelmondat','maximum'=>str_repeat('😀',1020).'x áz','invalid_type'=>['invalid'],'too_long'=>str_repeat('😀',1025)];$results=[];
foreach($values as $label=>$value){$start=hrtime(true);for($i=0;$i<500;$i++)Illuminate\Support\Facades\Validator::make(['password'=>$value],['password'=>App\Support\PasswordPolicy::rules(false)])->passes();$results[$label.'_mean_ms']=(hrtime(true)-$start)/1e6/500;}
$start=hrtime(true);for($i=0;$i<3;$i++)Illuminate\Support\Facades\Hash::make($values['maximum']);$argon=(hrtime(true)-$start)/1e6/3;
echo json_encode(['list_entries'=>$count,'initialization_ms'=>$initial,'php_heap_delta_bytes'=>$heap,'validation'=>$results,'argon_mean_ms'=>$argon,'argon_memory_kib'=>config('hashing.argon.memory'),'argon_time'=>config('hashing.argon.time'),'php_peak_heap_bytes'=>memory_get_peak_usage()],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
