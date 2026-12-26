<?php
require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || realpath(config('database.connections.sqlite.database')) !== realpath($database)) throw new RuntimeException('Izolált tesztkörnyezet szükséges.');
$kind = $argv[1] ?? '';
if (!in_array($kind, ['first','ready','invite','forced','reset','warehouses'], true)) throw new RuntimeException('Ismeretlen próbafolyamat.');
if ($kind === 'warehouses') {
    $ids=[];
    $count=isset($argv[2])?filter_var($argv[2],FILTER_VALIDATE_INT):3;
    if(!$count || $count<1 || $count>20) throw new RuntimeException('Érvénytelen tesztraktárszám.');
    for ($i=1;$i<=$count;$i++) $ids[]=App\Models\Warehouse::create(['warehouse_name'=>'Elrendezési próbaraktár '.$i.' – hosszú magyar raktárnév az északi telephely kihelyezett logisztikai részlegéhez', 'address'=>'Fiktív tesztcím '.$i])->getKey();
    echo json_encode(['ids'=>$ids]);exit;
}
Illuminate\Support\Facades\Notification::fake();
$user=App\Models\User::factory()->create(['password'=>Illuminate\Support\Facades\Hash::make('browser-test-password'), 'password_change_required'=>in_array($kind,['first','invite','forced'],true), 'password_reset_required'=>$kind==='forced', 'email_verified_at'=>in_array($kind,['first','invite'],true)?null:now()]);
$path=null;
if (in_array($kind,['invite','forced'],true)) {
    Illuminate\Support\Facades\DB::transaction(fn()=>app(App\Services\AccountActions::class)->issue($user,$kind==='invite'?'invite':'forced_password'));
    Illuminate\Support\Facades\Notification::assertSentOnDemand(App\Notifications\AccountActionLink::class,function($notification)use(&$path){$path=parse_url($notification->toMail(null)->actionUrl,PHP_URL_PATH);return true;});
} elseif($kind==='reset') {
    Illuminate\Support\Facades\DB::transaction(fn()=>app(App\Services\PasswordLinks::class)->send($user));
    Illuminate\Support\Facades\Notification::assertSentTo($user,Illuminate\Auth\Notifications\ResetPassword::class,function($notification)use($user,&$path){$url=$notification->toMail($user)->actionUrl;$path=parse_url($url,PHP_URL_PATH).'?'.parse_url($url,PHP_URL_QUERY);return true;});
}
echo json_encode(['email'=>$user->email,'path'=>$path]);
