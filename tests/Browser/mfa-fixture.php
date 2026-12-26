<?php
require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php'; $app->useStoragePath($runtime.'/storage');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || realpath(config('database.connections.sqlite.database')) !== realpath($database)) throw new RuntimeException('Izolált tesztkörnyezet szükséges.');
$action = $argv[1] ?? '';
if ($action === 'rate-cache') {
    if (($argv[2] ?? '') === 'on') file_put_contents($runtime.'/mfa-rate-cache', 'enabled');
    elseif (is_file($runtime.'/mfa-rate-cache')) unlink($runtime.'/mfa-rate-cache');
    exit;
}
if ($action === 'policy') {
    $roles = array_filter(explode(',', $argv[2] ?? ''));
    if (array_diff($roles, ['admin', 'manager', 'worker'])) throw new RuntimeException('Érvénytelen próbapolicy.');
    file_put_contents($runtime.'/mfa-required-roles', implode(',', $roles)); exit;
}
if ($action === 'create') {
    $user = App\Models\User::factory()->create(['role' => $argv[2] ?? 'worker', 'name' => 'MFA próbafiók', 'password' => Illuminate\Support\Facades\Hash::make('browser-test-password')]);
    if (in_array($argv[3] ?? '', ['active','active-codes'],true)) $user->forceFill(['mfa_secret' => OTPHP\TOTP::generate(new App\Support\MfaClock(), 32)->getSecret(), 'mfa_confirmed_at' => now(), 'mfa_version' => 1])->save();
    if (($argv[3] ?? '') === 'active-codes') for($i=0;$i<10;$i++) Illuminate\Support\Facades\DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>1,'code_hash'=>hash('sha256',random_bytes(32))]);
    echo json_encode(['id' => $user->id, 'email' => $user->email]); exit;
}
if ($action === 'provision-code') {
    $secret = trim(stream_get_contents(STDIN));
    echo OTPHP\TOTP::createFromSecret($secret, new App\Support\MfaClock())->at((int) $argv[2]); exit;
}
$user = App\Models\User::findOrFail((int) ($argv[2] ?? 0));
if ($action === 'profile-state') {
    $state=$argv[3] ?? '';
    if($state==='long') $user->forceFill(['name'=>str_repeat('Árvíztűrő Hosszú Név ',8),'email'=>str_repeat('a',60).'@'.str_repeat('raktar',7).'.example.test'])->save();
    elseif($state==='unverified') $user->forceFill(['email_verified_at'=>null,'email_verification_required'=>false])->save();
    elseif($state==='pending') Illuminate\Support\Facades\DB::transaction(function()use($user){$locked=App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();app(App\Services\AccountActions::class)->issue($locked,'email_change','pending@example.test');});
    else throw new RuntimeException('Ismeretlen profilpróba.');
    exit;
}
if ($action === 'codes-left') {
    $remaining = (int)($argv[3] ?? -1); if ($remaining < 0 || $remaining > 10) throw new RuntimeException('Érvénytelen kódszám.');
    $keep = Illuminate\Support\Facades\DB::table('mfa_recovery_codes')->where('user_id',$user->id)->whereNull('used_at')->orderBy('id')->limit($remaining)->pluck('id');
    Illuminate\Support\Facades\DB::table('mfa_recovery_codes')->where('user_id',$user->id)->whereNotIn('id',$keep)->update(['used_at'=>now()]); exit;
}
if ($action === 'partial') { $user->forceFill(['mfa_confirmed_at' => null])->save(); exit; }
if ($action === 'encoded-email') {
    $user->forceFill(['email' => 'mfa%3Aproba'.$user->id.'@example.test'])->save();
    echo json_encode(['id' => $user->id, 'email' => $user->email]); exit;
}
if ($action === 'code') { echo OTPHP\TOTP::createFromSecret($user->mfa_secret, new App\Support\MfaClock())->at((int) $argv[3]); exit; }
if ($action === 'zero-time') {
    $totp=OTPHP\TOTP::createFromSecret($user->mfa_secret,new App\Support\MfaClock());
    for($time=(int)$argv[3];$time<(int)$argv[3]+30000;$time+=30) if(str_starts_with($totp->at($time),'0')) { echo $time; exit; }
    throw new RuntimeException('Nem található próba-időpont.');
}
if ($action === 'inspect') {
    echo json_encode(['active' => App\Support\MfaState::active($user), 'version' => $user->mfa_version, 'access' => $user->access_version,
        'recovery' => $user->mfa_recovery_required, 'forced' => $user->password_reset_required,
        'codes' => Illuminate\Support\Facades\DB::table('mfa_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->count(),
        'events' => $user->accessEvents()->where('action','like','mfa_%')->pluck('action')->all()]); exit;
}
if ($action === 'revoke') {
    Illuminate\Support\Facades\DB::transaction(function () use ($user) { $current=App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail(); App\Services\UserAccess::revoke($current); $current->save(); }); exit;
}
throw new RuntimeException('Ismeretlen MFA-próba.');
