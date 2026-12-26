<?php

require __DIR__.'/environment.php'; require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$app->useStoragePath($runtime.'/storage');$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('testing')||config('database.default')!=='sqlite'||realpath(config('database.connections.sqlite.database'))!==realpath($database))throw new RuntimeException('Izolált tesztkörnyezet szükséges.');
$user=App\Models\User::findOrFail((int)($argv[2]??0));
switch($argv[1]??''){
    case 'legacy-cookie':
        // Isolated browser test only. Returned into an anonymous pipe; never log this value.
        $token=Illuminate\Support\Str::random(60);$user->setRememberToken($token);$user->save();
        $guard=Illuminate\Support\Facades\Auth::guard('web');$name=$guard->getRecallerName();
        $value=$user->id.'|'.$token.'|'.$guard->hashPasswordForCookie($user->password);
        $encrypted=app('encrypter')->encrypt(Illuminate\Cookie\CookieValuePrefix::create($name,app('encrypter')->getKey()).$value,false);
        echo json_encode(['name'=>$name,'value'=>$encrypted,'httpOnly'=>true,'sameSite'=>'Lax'],JSON_THROW_ON_ERROR);break;
    case 'list':
        echo App\Models\AuthSession::where('user_id',$user->id)->orderBy('id')->get(['id','state','revoked_at'])->toJson();break;
    case 'revoke':
        Illuminate\Support\Facades\DB::transaction(function()use($user,$argv){
            $current=App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            app(App\Services\SessionRegistry::class)->revokeRecordLocked($current,$argv[3],'user_request',$current->id);
        });break;
    case 'all':
        Illuminate\Support\Facades\DB::transaction(function()use($user){
            $current=App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            App\Services\UserAccess::revoke($current,'all_sessions');$current->save();
        });break;
    case 'counts':
        echo json_encode(['products'=>App\Models\Product::count(),'movements'=>App\Models\InventoryMovement::count()],JSON_THROW_ON_ERROR);break;
    default:throw new RuntimeException('Ismeretlen sessionpróba.');
}
