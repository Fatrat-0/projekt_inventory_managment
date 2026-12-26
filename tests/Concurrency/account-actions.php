<?php

use App\Models\User;
use App\Services\{AccountActions, UserAccess};
use App\Notifications\AccountActionLink;
use Illuminate\Support\Facades\{Artisan, DB, Notification};
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($app->configurationIsCached()) throw new RuntimeException('Cache-elt konfigurációval nem futtatható.');

function connection(string $name): void {
    if (!preg_match('/\Ainventory_account_test_[a-f0-9]{16}\z/', $name)) throw new RuntimeException('Érvénytelen tesztadatbázis.');
    $cfg = config('database.connections.mysql');
    if (!in_array($cfg['host'], ['127.0.0.1','localhost','::1'], true)) throw new RuntimeException('Csak helyi MySQL engedélyezett.');
    $cfg['database'] = $name; $cfg['url'] = null;
    config(['database.connections.account_test' => $cfg, 'database.default' => 'account_test', 'app.env' => 'testing']);
    DB::purge('account_test');
}

if (($argv[1] ?? '') === '--worker') {
    connection($argv[2]);
    $directory = realpath($argv[3]);
    $root = realpath(__DIR__.'/../../storage/framework/testing/9e2');
    if (!$directory || dirname($directory) !== $root || !preg_match('/\Arace-[a-f0-9]{16}\z/', basename($directory))) throw new RuntimeException('Érvénytelen munkakönyvtár.');
    $job = json_decode(file_get_contents($directory.'/job.json'), true, flags: JSON_THROW_ON_ERROR);
    file_put_contents($directory.'/ready-'.$argv[4], 'ready');
    $until = microtime(true) + 25;
    while (!is_file($directory.'/go')) { if (microtime(true) > $until) exit(3); usleep(10000); }
    try {
        if ($job['public_recovery'] ?? false) {
            $changed = DB::transaction(function () use ($job) {
                $user = User::whereKey($job['target'])->lockForUpdate()->firstOrFail();
                $before = $job['public_broker'] ? DB::table('password_reset_tokens')->where('email',$user->email)->value('token') : DB::table('account_actions')->where('user_id',$user->id)->count();
                app(App\Services\PasswordLinks::class)->requestPublic($user);
                $after = $job['public_broker'] ? DB::table('password_reset_tokens')->where('email',$user->email)->value('token') : DB::table('account_actions')->where('user_id',$user->id)->count();
                return $before !== $after;
            });
            echo $changed ? 'accepted' : 'blocked'; exit(0);
        }
        if ($job['broker_race'] ?? false) {
            config(['session.driver' => 'array']);
            $request = Illuminate\Http\Request::create('/reset-password', 'POST', ['email' => $job['email'], 'token' => $job['token'], 'password' => $job['password'], 'password_confirmation' => $job['password']]);
            $session = app('session')->driver('array'); $session->start(); $request->setLaravelSession($session);
            app()->instance('request', $request);
            app(App\Http\Controllers\Auth\NewPasswordController::class)->store($request);
            echo $session->has('errors') ? 'blocked' : 'accepted';
            exit(0);
        }
        if (($job['force_double'] ?? false) || (($job['force_race'] ?? false) && $argv[4] === '1')) {
            app(UserAccess::class)->forcePassword(User::findOrFail($job['admin']), User::findOrFail($job['target']), $job['version'], 'compromised');
        } else app(AccountActions::class)->redeem($job['token'], $job['password']);
        echo 'accepted';
    }
    catch (Illuminate\Validation\ValidationException|Symfony\Component\HttpKernel\Exception\ConflictHttpException) { echo 'blocked'; }
    catch (Throwable $e) { fwrite(STDERR, get_class($e)); exit(1); }
    exit(0);
}

$database = 'inventory_account_test_'.bin2hex(random_bytes(8));
$cfg = config('database.connections.mysql');
if (!in_array($cfg['host'], ['127.0.0.1','localhost','::1'], true)) throw new RuntimeException('Csak helyi MySQL engedélyezett.');
$cfg['database'] = null; $cfg['url'] = null;
config(['database.connections.account_admin' => $cfg]);
$admin = DB::connection('account_admin');
$created = false; $directories = []; $processes = []; $exit = 1;
try {
    $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true; connection($database);
    Artisan::call('migrate', ['--database' => 'account_test', '--force' => true]);
    config(['mail.default' => 'array']);
    User::factory()->create(['role' => 'admin']);
    foreach (['invite', 'verify', 'email_change', 'force_race', 'broker_race', 'force_double', 'public_forced', 'public_invite', 'public_broker'] as $purpose) {
        Notification::fake();
        $user = User::factory()->unverified()->create(['password_change_required' => in_array($purpose, ['invite', 'force_race', 'public_invite', 'public_forced'], true), 'password_reset_required' => $purpose === 'public_forced']);
        $token = null;
        if (in_array($purpose, ['broker_race','public_broker'], true)) {
            DB::transaction(fn () => app(App\Services\PasswordLinks::class)->send($user->fresh()));
            Notification::assertSentTo($user, Illuminate\Auth\Notifications\ResetPassword::class, function ($notification) use (&$token) { $token = $notification->token; return true; });
        } else {
            DB::transaction(fn () => app(AccountActions::class)->issue($user->fresh(), match ($purpose) { 'force_race', 'force_double', 'public_invite' => 'invite', 'public_forced' => 'forced_password', default => $purpose }, $purpose === 'email_change' ? 'changed-'.bin2hex(random_bytes(4)).'@example.test' : null));
            Notification::assertSentOnDemand(AccountActionLink::class, function ($notification) use (&$token) {
                $token = basename(parse_url($notification->toMail(null)->actionUrl, PHP_URL_PATH)); return true;
            });
        }
        if (str_starts_with($purpose,'public_')) {
            if ($purpose === 'public_broker') DB::table('password_reset_tokens')->where('email',$user->email)->update(['created_at'=>now()->subMinutes(61)]);
            else DB::table('account_actions')->where('user_id',$user->id)->update(['expires_at'=>now()->subMinute()]);
        }
        $directory = __DIR__.'/../../storage/framework/testing/9e2/race-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700, true); $directory = realpath($directory); $directories[] = $directory;
        file_put_contents($directory.'/job.json', json_encode(['public_recovery' => str_starts_with($purpose,'public_'), 'public_broker' => $purpose === 'public_broker', 'token' => $token, 'password' => 'párhuzamos teszt jelmondat', 'force_double' => $purpose === 'force_double', 'force_race' => $purpose === 'force_race', 'broker_race' => $purpose === 'broker_race', 'email' => $user->email, 'admin' => User::where('role','admin')->value('id'), 'target' => $user->id, 'version' => $user->fresh()->lock_version]));
        $processes = [];
        for ($i=0; $i<2; $i++) {
            $p = new Process([PHP_BINARY, __FILE__, '--worker', $database, $directory, (string) $i], dirname(__DIR__, 2), ['ARGON_MEMORY'=>'1024','ARGON_TIME'=>'1']);
            $p->setTimeout(40); $p->start(); $processes[] = $p;
        }
        $until = microtime(true)+25;
        while (!is_file($directory.'/ready-0') || !is_file($directory.'/ready-1')) {
            if (microtime(true)>$until) throw new RuntimeException('A munkafolyamat nem készült el időben.'); usleep(10000);
        }
        touch($directory.'/go'); $results = [];
        foreach ($processes as $p) { if ($p->wait() !== 0) throw new RuntimeException('A versenyfolyamat hibázott.'); $results[] = $p->getOutput(); }
        sort($results);
        if ($results !== ['accepted','blocked']) throw new RuntimeException('Nem pontosan egy beváltás sikerült.');
        if ($purpose === 'force_double' && (DB::table('account_actions')->where('user_id', $user->id)->where('purpose', 'forced_password')->count() !== 1 || $user->accessEvents()->where('action','force_password')->count() !== 1)) throw new RuntimeException('Dupla force-reset vagy token keletkezett.');
        if (str_starts_with($purpose,'public_') && $user->accessEvents()->where('action','recovery_requested')->count() !== 1) throw new RuntimeException('Nem pontosan egy nyilvános helyreállítás készült.');
        echo 'PASS: '.$purpose.' egyszeri párhuzamos MySQL-beváltás'.PHP_EOL;
    }
    $exit = 0;
} catch (Throwable $e) { fwrite(STDERR, get_class($e).': '.($e instanceof RuntimeException ? $e->getMessage() : 'Izolált vizsgálati hiba.').PHP_EOL); }
finally {
    foreach ($processes as $p) if ($p->isRunning()) $p->stop();
    foreach ($directories as $directory) {
        // Only known files in our verified, randomly allocated directory are removed.
        foreach (['job.json','ready-0','ready-1','go'] as $file) if (is_file($directory.'/'.$file)) unlink($directory.'/'.$file);
        rmdir($directory);
    }
    DB::disconnect('account_test');
    if ($created && preg_match('/\Ainventory_account_test_[a-f0-9]{16}\z/', $database)) $admin->statement("DROP DATABASE `{$database}`");
}
exit($exit);
