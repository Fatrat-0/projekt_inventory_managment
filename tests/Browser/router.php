<?php

require __DIR__.'/environment.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath($root.'/public/'.rawurldecode($path));
if ($file && str_starts_with($file, realpath($root.'/public').DIRECTORY_SEPARATOR)
    && is_file($file) && pathinfo($file, PATHINFO_EXTENSION) !== 'php') return false;
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($runtime.'/storage');
// Never borrow the developer's Vite/HMR server through public/hot: the test origin and
// its worker assets must stay isolated and must exercise the production build.
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\BootProviders::class,
    fn ($app) => $app->make(Illuminate\Foundation\Vite::class)->useHotFile($runtime.'/isolated-vite.hot'));
// Opt-in aggregate diagnostics in the disposable runner. Never SQL, parameters,
// query strings, credentials or account/reset URLs.
if (is_file($runtime.'/session-query-counts')) {
    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\BootProviders::class, function ($app) use ($runtime, $path) {
        if ($app['config']->get('app.env') !== 'testing' || $app['config']->get('database.default') !== 'sqlite') throw new RuntimeException('Izolált környezet szükséges.');
        if (!in_array($path, ['/profile', '/products', '/dashboard', '/profile/munkamenetek', '/munkamenet/allapot', '/munkamenet/aktivitas'], true)) return;
        $count = 0;
        Illuminate\Support\Facades\DB::listen(function () use (&$count) { $count++; });
        $app->terminating(function () use ($runtime, $path, &$count) { file_put_contents($runtime.'/session-query-counts.jsonl', json_encode(['path' => $path, 'queries' => $count])."\n", FILE_APPEND); });
    });
}
// Only the disposable SQLite runner can opt into this local manual drill.
if (is_file($runtime.'/manual-session-timeouts')) {
    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) {
        if ($app['config']->get('app.env') !== 'testing' || $app['config']->get('database.default') !== 'sqlite') throw new RuntimeException('Izolált környezet szükséges.');
        foreach (['admin','manager','worker'] as $role) $app['config']->set('session_security.roles.'.$role, ['idle_seconds'=>180,'absolute_seconds'=>480]);
    });
}
// Opt-in persistent limiter storage for the dedicated cross-request MFA regression only.
if (is_file($runtime.'/mfa-rate-cache')) {
    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class,
        fn ($app) => $app['config']->set('cache.default', 'file'));
}
// Test-only MFA policy; never reads or writes the Laragon .env file.
if (is_file($runtime.'/mfa-required-roles')) {
    $mfaRoles = array_filter(explode(',', trim(file_get_contents($runtime.'/mfa-required-roles'))));
    if (array_diff($mfaRoles, ['admin', 'manager', 'worker'])) throw new RuntimeException('Invalid isolated MFA policy.');
    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class,
        fn ($app) => $app['config']->set('mfa.required_roles', array_values($mfaRoles)));
}
// Optional loopback-only SMTP sink, allocated and removed by an isolated browser spec.
if (is_file($runtime.'/smtp-port')) {
    $smtpPort = filter_var(trim(file_get_contents($runtime.'/smtp-port')), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
    if (!$smtpPort) throw new RuntimeException('Invalid isolated SMTP port.');
    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) use ($smtpPort) {
        $app['config']->set(['mail.default' => 'smtp', 'mail.mailers.smtp' => [
            'transport' => 'smtp', 'scheme' => 'smtp', 'host' => '127.0.0.1', 'port' => $smtpPort,
            'username' => null, 'password' => null, 'timeout' => 5, 'auto_tls' => false,
        ], 'mail.from' => ['address' => 'security@example.test', 'name' => 'Készletkezelő']]);
    });
}
// Use a browser-context clock only on this isolated test server.
$testTime = $_COOKIE['inventory_browser_test_time'] ?? '';
if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $testTime)) {
    Illuminate\Support\Carbon::setTestNow($testTime);
    // Keep browser cookies and the file-backed session valid when testing arbitrary calendar dates.
    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) {
        $app['config']->set(['session.expire_on_close' => true, 'session.lifetime' => 5256000]);
    });
}
$app->handleRequest(Illuminate\Http\Request::capture());
