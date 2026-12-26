<?php

// Every database is allocated here with a random guarded name; the application DB is never migrated.
use App\Models\User;
use App\Services\{Mfa, UserAccess};
use App\Support\MfaClock;
use Illuminate\Support\Facades\{Artisan, DB, Hash};
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($app->configurationIsCached()) throw new RuntimeException('Cache-elt konfigurációval nem futtatható.');

function mfaConnect(string $database): void {
    if (!preg_match('/\Ainventory_mfa_test_[a-f0-9]{16}\z/D', $database)) throw new RuntimeException('Érvénytelen tesztadatbázis.');
    $cfg = config('database.connections.mysql');
    if (!in_array($cfg['host'], ['127.0.0.1','localhost','::1'], true)) throw new RuntimeException('Csak helyi MySQL engedélyezett.');
    $cfg['database'] = $database; $cfg['url'] = null;
    config(['database.connections.mfa_test' => $cfg, 'database.default' => 'mfa_test', 'app.env' => 'testing', 'mail.default' => 'array']);
    DB::purge('mfa_test');
}
function mfaCheck(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }

if (($argv[1] ?? '') === '--worker') {
    mfaConnect($argv[2]);
    $directory = realpath($argv[3]); $root = realpath(__DIR__.'/../../storage/framework/testing/9e3');
    if (!$directory || dirname($directory) !== $root || !preg_match('/\Arace-[a-f0-9]{16}\z/D', basename($directory))) throw new RuntimeException('Érvénytelen próbakönyvtár.');
    // Code/password travel only through a private anonymous pipe, never a file, URL or process argument.
    $job = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $user = User::findOrFail($job['user']);
    file_put_contents($directory.'/ready-'.$argv[4], 'ready');
    $until = microtime(true) + 25;
    while (!is_file($directory.'/go')) { if (microtime(true) > $until) exit(3); usleep(10000); }
    try {
        if ($job['operation'] === 'reset') {
            $actor = User::findOrFail($job['admin']);
            $request = Illuminate\Http\Request::create('/mfa/helyreallitas/'.$user->id, 'POST');
            $session = app('session')->driver('array'); $session->start(); $request->setLaravelSession($session);
            app()->instance('request', $request); $request->setUserResolver(fn () => $actor);
            app(Mfa::class)->resetByAdmin($request, $user, $user->lock_version, $job['password'], '', false, 'lost_authenticator', true);
            echo 'accepted';
        } elseif (str_starts_with($job['operation'], 'login_')) {
            config(['session.driver' => 'array']);
            $request = Illuminate\Http\Request::create('/mfa/ellenorzes', 'POST');
            $session = app('session')->driver('array'); $session->start(); $request->setLaravelSession($session);
            app()->instance('session.store', $session); app()->instance('request', $request);
            Illuminate\Support\Facades\Auth::forgetGuards();
            app(Mfa::class)->begin($request, $user, true);
            app(Mfa::class)->verify($request, $job['code'], $job['operation'] === 'login_recovery');
            mfaCheck(Illuminate\Support\Facades\Auth::check() && App\Support\MfaState::valid($request, Illuminate\Support\Facades\Auth::user()), 'A végleges MFA-session nem érvényes.');
            echo 'accepted';
        } elseif ($job['operation'] === 'revoke') {
            DB::transaction(function () use ($user) { $current=User::whereKey($user->id)->lockForUpdate()->firstOrFail(); UserAccess::revoke($current); $current->save(); });
            echo 'accepted';
        } else {
            echo app(Mfa::class)->consume($user, $job['code'], $job['operation'] === 'recovery') ? 'accepted' : 'blocked';
        }
    } catch (Illuminate\Validation\ValidationException|Symfony\Component\HttpKernel\Exception\HttpException $exception) {
        echo 'blocked';
    }
    catch (Throwable $exception) { fwrite(STDERR, get_class($exception)); exit(1); }
    exit(0);
}

$database = 'inventory_mfa_test_'.bin2hex(random_bytes(8));
$cfg = config('database.connections.mysql');
if (!in_array($cfg['host'], ['127.0.0.1','localhost','::1'], true)) throw new RuntimeException('Csak helyi MySQL engedélyezett.');
$cfg['database'] = null; $cfg['url'] = null; config(['database.connections.mfa_admin' => $cfg]);
$adminConnection = DB::connection('mfa_admin'); $created = false; $directories = []; $processes = [];
try {
    $adminConnection->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); $created = true;
    mfaConnect($database); Artisan::call('migrate', ['--database' => 'mfa_test', '--force' => true]);
    $admin = User::factory()->create(['role' => 'admin', 'password' => Hash::make('concurrency-mfa-password')])->fresh();
    $cases = ['totp-double','recovery-double','totp-reset','recovery-reset','totp-revoke','recovery-revoke','login-totp-double','login-recovery-double','login-totp-reset'];
    foreach ($cases as $case) {
        $secret = OTPHP\TOTP::generate(new MfaClock(), 32)->getSecret();
        $user = User::factory()->create(['role' => 'worker', 'mfa_secret' => $secret, 'mfa_confirmed_at' => now(), 'mfa_version' => 1])->fresh();
        $recovery = str_contains($case, 'recovery'); $login = str_starts_with($case, 'login-');
        $code = $recovery ? implode('-', str_split(bin2hex(random_bytes(16)), 8)) : OTPHP\TOTP::createFromSecret($secret, new MfaClock())->at(now()->timestamp);
        if ($recovery) DB::table('mfa_recovery_codes')->insert(['user_id' => $user->id, 'mfa_version' => 1, 'code_hash' => hash('sha256', $code)]);
        $directory = __DIR__.'/../../storage/framework/testing/9e3/race-'.bin2hex(random_bytes(8)); mkdir($directory, 0700, true); $directory = realpath($directory); $directories[] = $directory;
        $processes = [];
        for ($i = 0; $i < 2; $i++) {
            $operation = $i === 1 && str_ends_with($case, '-reset') ? 'reset' : ($i === 1 && str_ends_with($case, '-revoke') ? 'revoke' : ($login ? ($recovery ? 'login_recovery' : 'login_totp') : ($recovery ? 'recovery' : 'totp')));
            $p = new Process([PHP_BINARY, __FILE__, '--worker', $database, $directory, (string) $i], dirname(__DIR__, 2), ['ARGON_MEMORY'=>'1024','ARGON_TIME'=>'1']);
            $p->setInput(json_encode(['operation'=>$operation,'user'=>$user->id,'admin'=>$admin->id,'code'=>$code,'password'=>'concurrency-mfa-password'], JSON_THROW_ON_ERROR));
            $p->setTimeout(40); $p->start(); $processes[] = $p;
        }
        $until = microtime(true) + 25;
        while (!is_file($directory.'/ready-0') || !is_file($directory.'/ready-1')) { if (microtime(true) > $until) throw new RuntimeException('A párhuzamos próba nem indult el.'); usleep(10000); }
        file_put_contents($directory.'/go', 'go'); $results = [];
        foreach ($processes as $p) { $p->wait(); if ($p->getErrorOutput()) fwrite(STDERR, $p->getErrorOutput().PHP_EOL); mfaCheck($p->isSuccessful(), 'A párhuzamos MFA-próba futtatása hibás.'); $results[] = trim($p->getOutput()); }
        if (str_ends_with($case, '-double')) mfaCheck(count(array_filter($results, fn ($result) => $result === 'accepted')) === 1, 'Egy kód pontosan egyszer használható.');
        else {
            mfaCheck($results[1] === 'accepted', 'A visszavonás/helyreállítás nem maradhat el.');
            mfaCheck($user->fresh()->access_version > $user->access_version, 'A hozzáférést vissza kell vonni.');
            try { $accepted = app(Mfa::class)->consume($user, $code, $recovery); } catch (Symfony\Component\HttpKernel\Exception\HttpException) { $accepted = false; }
            mfaCheck(!$accepted, 'Visszavont hozzáféréssel nem fogadható el régi kód.');
            if (str_ends_with($case, '-reset')) mfaCheck($user->fresh()->mfa_recovery_required && $user->fresh()->password_reset_required, 'A helyreállítás nem adhat teljes hozzáférést.');
        }
        echo $case.': rendben'.PHP_EOL;
    }
    echo count($cases).'/'.count($cases).' izolált MySQL MFA-konkurenciapróba sikeres.'.PHP_EOL;
} finally {
    foreach ($processes as $p) if ($p->isRunning()) $p->stop();
    foreach ($directories as $directory) {
        $root = realpath(__DIR__.'/../../storage/framework/testing/9e3');
        if (dirname($directory) !== $root || !preg_match('/\Arace-[a-f0-9]{16}\z/D', basename($directory))) throw new RuntimeException('Érvénytelen takarítási cél.');
        foreach (glob($directory.'/*') as $file) unlink($file); rmdir($directory);
    }
    DB::disconnect('mfa_test');
    if ($created && preg_match('/\Ainventory_mfa_test_[a-f0-9]{16}\z/D', $database)) $adminConnection->statement("DROP DATABASE `{$database}`");
}
