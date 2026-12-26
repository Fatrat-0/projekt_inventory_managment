<?php
require __DIR__.'/environment.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite' || realpath(config('database.connections.sqlite.database')) !== realpath($database)) throw new RuntimeException('Izolált környezet szükséges.');
$user = App\Models\User::factory()->create();
$token = Illuminate\Support\Facades\Password::createToken($user);
Illuminate\Support\Facades\DB::table('password_reset_tokens')->where('email', $user->email)->update(['account_id' => $user->id, 'account_access_version' => (int) $user->access_version]);
// Only the private test pipe receives the link; never emit it into test logs.
echo route('password.reset', ['token' => $token, 'email' => $user->email], absolute: false);
