<?php
require __DIR__.'/environment.php';require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||realpath(config('database.connections.sqlite.database'))!==realpath($database))throw new RuntimeException('Izolált tesztkörnyezet szükséges.');
Illuminate\Support\Carbon::setTestNow('2026-12-17T12:00:00Z');
$user=App\Models\User::findOrFail((int)($argv[2]??0));
$make=function(string $state='authenticated')use($user){
    $r=Illuminate\Http\Request::create('/profile/munkamenetek');$s=new Illuminate\Session\Store('test',new Illuminate\Session\ArraySessionHandler(120));$s->start();$r->setLaravelSession($s);$r->setUserResolver(fn()=>$user);
    App\Support\MfaState::prove($r,$user);
    $row=app(App\Services\SessionRegistry::class)->admit($r,$user,App\Support\MfaState::active($user)?'password_totp':'password');
    $row->forceFill(['browser'=>'Firefox','platform'=>'Linux','device_type'=>'desktop','masked_ip'=>'2001:db8:abcd::/48',...match($state){
        'expired'=>['expires_at'=>now()->subSecond()],'old_epoch'=>['access_version'=>$user->access_version+1],
        'revoked','logged_out'=>['state'=>$state,'revoked_at'=>now()],default=>['state'=>$state]}])->save();return $row->id;
};
switch($argv[1]??''){
    case 'layout':
        $long=($argv[4]??'')==='long';
        App\Models\AuthSession::where('user_id',$user->id)->update(['browser'=>$long?'Firefox Developer Edition':'Chrome','platform'=>$long?'Microsoft Windows Professional':'Windows','device_type'=>'desktop']);
        if(($argv[3]??'')==='multiple')foreach(['password_totp','password_recovery'] as $method){
            $id=$make();App\Models\AuthSession::whereKey($id)->update(['browser'=>'Firefox Developer Edition','platform'=>'Microsoft Windows Professional','device_type'=>$method==='password_totp'?'tablet':'unknown','auth_method'=>$method]);
        }
        break;
    case 'others':$count=(int)($argv[3]??1);if($count<1||$count>150)throw new RuntimeException('Érvénytelen próbaféldányszám.');$ids=[];for($i=0;$i<$count;$i++)$ids[]=$make();echo json_encode($ids);break;
    case 'mixed':foreach(['mfa_pending','restricted','expired','revoked','logged_out','old_epoch'] as $state)$make($state);break;
    case 'pending':echo $make('mfa_pending');break;
    case 'long':$id=$make();App\Models\AuthSession::whereKey($id)->update(['browser'=>'Hosszú böngészőmegnevezés','platform'=>'Ismeretlen rendszer – bemutató']);break;
    case 'recovery':
        $code=implode('-',str_split(bin2hex(random_bytes(16)),8));Illuminate\Support\Facades\DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>$user->mfa_version,'code_hash'=>hash('sha256',$code)]);
        echo $code;break; // Private test pipe only; never log this value.
    default:throw new RuntimeException('Ismeretlen munkamenetpróba.');
}
