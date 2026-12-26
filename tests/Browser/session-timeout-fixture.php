<?php
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||realpath(config('database.connections.sqlite.database'))!==realpath($database))throw new RuntimeException('Izolált környezet szükséges.');
$user=App\Models\User::findOrFail((int)$argv[2]);
Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::createFromTimestamp((int)$argv[3]));
$row=App\Models\AuthSession::where('user_id',$user->id)->whereNull('revoked_at')->orderByDesc('authenticated_at')->firstOrFail();
if(in_array($argv[1],['idle','absolute','overlap','tie'],true)){
    $seconds=(int)$argv[4];$policy=App\Support\SessionTimeouts::policy($user);
    if($argv[1]==='idle')$row->forceFill(['authenticated_at'=>now()->subSeconds($policy['idle_seconds']+60),'last_activity_at'=>now()->subSeconds($policy['idle_seconds']-$seconds)]);
    elseif(in_array($argv[1],['overlap','tie'],true)) $row->forceFill([
        'authenticated_at'=>now()->subSeconds($policy['absolute_seconds']-($argv[1]==='tie'?$seconds:$seconds*2)),
        'last_activity_at'=>now()->subSeconds($policy['idle_seconds']-$seconds),
    ]);
    else $row->forceFill(['authenticated_at'=>now()->subSeconds($policy['absolute_seconds']-$seconds),'last_activity_at'=>now()]);
    $row->expires_at=now()->addSeconds($seconds);$row->save();
}elseif($argv[1]!=='state')throw new RuntimeException('Ismeretlen próbafolyamat.');
echo json_encode(['timing'=>app(App\Services\SessionRegistry::class)->timing($row,$user),'count'=>App\Models\AuthSession::where('user_id',$user->id)->count()],JSON_THROW_ON_ERROR);
