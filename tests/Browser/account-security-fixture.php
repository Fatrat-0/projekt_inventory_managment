<?php
require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || realpath(config('database.connections.sqlite.database')) !== realpath($database)) throw new RuntimeException('Izolált tesztkörnyezet szükséges.');
$action = $argv[1] ?? '';
if ($action === 'smtp') {
    $port = filter_var($argv[2] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
    if (!$port) throw new RuntimeException('Érvénytelen tesztport.');
    file_put_contents($runtime.'/smtp-port', (string) $port); exit;
}
if ($action === 'smtp-off') { if (is_file($runtime.'/smtp-port')) unlink($runtime.'/smtp-port'); exit; }
if ($action === 'create') {
    $pending = ($argv[2] ?? '') === 'pending';
    $user = App\Models\User::factory()->create(['name' => 'Biztonsági próbafiók', 'password' => Illuminate\Support\Facades\Hash::make('browser-test-password'), 'password_change_required' => $pending, 'email_verified_at' => $pending ? null : now()]);
    Illuminate\Support\Facades\Notification::fake();
    Illuminate\Support\Facades\DB::transaction(fn () => app(App\Services\AccountActions::class)->issue($user->fresh(), 'invite'));
    echo json_encode(['id' => $user->id, 'email' => $user->email]); exit;
}
$user = App\Models\User::findOrFail((int) ($argv[2] ?? 0));
if ($action === 'inspect') {
    $db = Illuminate\Support\Facades\DB::table('account_actions')->where('user_id', $user->id);
    $latest = (clone $db)->latest('id')->first();
    echo json_encode(['version' => $user->access_version, 'forced' => $user->password_reset_required, 'actions' => $db->count(),
        'force_events' => $user->accessEvents()->where('action','force_password')->count(), 'purpose' => $latest->purpose,
        'delivery' => $latest->delivery, 'old_token_valid' => (clone $db)->where('purpose','invite')->where('access_version',$user->access_version)->whereNull('consumed_at')->exists()]); exit;
}
throw new RuntimeException('Ismeretlen tesztművelet.');
