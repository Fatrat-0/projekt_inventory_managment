<?php

require __DIR__.'/environment.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'sqlite') throw new RuntimeException('Kizárólag izolált böngészőtesztben használható.');

if (($argv[1] ?? '') === 'new-worker') {
    $worker = App\Models\User::factory()->create(['password' => Illuminate\Support\Facades\Hash::make('browser-test-password')]);
    echo json_encode(['id' => $worker->id, 'email' => $worker->email]);
    exit;
}

Illuminate\Support\Facades\Notification::fake();
config(['mail.default' => 'array']);
$user = App\Models\User::where('email', $argv[1] ?? '')->firstOrFail();
Illuminate\Support\Facades\DB::transaction(function () use ($user) {
    $current = App\Models\User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    app(App\Services\AccountActions::class)->issue($current, 'verify');
});
$url = null;
Illuminate\Support\Facades\Notification::assertSentOnDemand(App\Notifications\AccountActionLink::class,
    function ($notification) use (&$url) { $url = $notification->toMail(null)->actionUrl; return true; });
echo json_encode(['path' => parse_url($url, PHP_URL_PATH)]);
