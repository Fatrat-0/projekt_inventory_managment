<?php

// php tests/Integration/mysql-timezone.php — owns only inventory_time_test_<random>.
use App\Support\{BusinessTime, PlanningTime};
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{DB, Date};
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function timeCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}

function assertTimeDatabase($connection, string $name): void
{
    if (!preg_match('/^inventory_time_test_[a-f0-9]{16}$/D', $name)
        || $connection->getConfig('database') !== $name
        || $connection->selectOne('SELECT DATABASE() AS db')->db !== $name) {
        throw new RuntimeException('A tényleges tesztadatbázis elkülönítése nem igazolt.');
    }
}

// An independently bootstrapped cached-config process checks the actual Laravel connector.
if (($argv[1] ?? '') === '--cached') {
    $name = $argv[2] ?? '';
    if (!$app->configurationIsCached() || getenv('INVENTORY_TIME_TEST_DATABASE') !== $name) {
        throw new RuntimeException('Az izolált konfigurációcache nem igazolt.');
    }
    $db = DB::connection();
    assertTimeDatabase($db, $name);
    $expectedZone = '+00:00';
    $expectedConfig = '+00:00';
    foreach ([false, true] as $reconnect) {
        if ($reconnect) DB::reconnect();
        if (DB::connection()->getConfig('timezone') !== $expectedConfig
            || DB::connection()->selectOne('SELECT @@session.time_zone AS zone')->zone !== $expectedZone) {
            throw new RuntimeException('A cache-elt kapcsolat időzónája eltér a várt állapottól.');
        }
    }
    echo "Cache-elt CLI/worker bootstrap és újracsatlakozás: {$expectedZone}.\n";
    exit(0);
}

if ($app->configurationIsCached()) throw new RuntimeException('A futtató nem használhatja a normál konfigurációcache-t.');
$normalConfig = config('database.connections.mysql');
if (!in_array($normalConfig['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
    throw new RuntimeException('Az időzónateszt csak helyi MySQL-kiszolgálón futhat.');
}
$name = 'inventory_time_test_'.bin2hex(random_bytes(8));
$normalDatabase = $normalConfig['database'];
$adminConfig = array_replace($normalConfig, ['database' => null, 'url' => null, 'timezone' => '+00:00']);
config(['database.connections.time_admin' => $adminConfig]);
$admin = DB::connection('time_admin');
$created = false;
$cacheRelative = 'storage/framework/inventory-time-'.substr($name, strlen('inventory_time_test_'));
$cacheDirectory = base_path($cacheRelative);
$checks = 0;
$exit = 1;

class TimezoneProbe extends Model
{
    protected $table = 'timezone_probes';
    protected $guarded = [];
    protected function casts(): array
    {
        return ['stamp' => 'immutable_datetime', 'moment' => 'immutable_datetime', 'calendar_date' => 'immutable_date'];
    }
}

try {
    // Both the intended name and actual administrative connection are checked before CREATE/DROP.
    if ($name === $normalDatabase || !preg_match('/^inventory_time_test_[a-f0-9]{16}$/D', $name)
        || $admin->selectOne('SELECT DATABASE() AS db')->db !== null) {
        throw new RuntimeException('A saját tesztséma létrehozása nem biztonságos.');
    }
    $admin->statement("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    // Use the permanent UTC convention from the actual application configuration.
    $enabled = config('database');
    timeCheck($enabled['connections']['mysql']['timezone'] === '+00:00'
        && $enabled['connections']['mariadb']['timezone'] === '+00:00', 'A kapcsolatok állandó UTC-beállítása hiányzik.');
    $config = array_replace($enabled['connections']['mysql'], ['database' => $name, 'url' => null]);
    config(['database.connections.time_test' => $config, 'database.default' => 'time_test']);
    $db = DB::connection();
    assertTimeDatabase($db, $name);
    $globalZone = $db->selectOne('SELECT @@global.time_zone AS zone')->zone;
    timeCheck($db->selectOne('SELECT @@session.time_zone AS zone')->zone === '+00:00', 'A tényleges kapcsolat nem UTC.');
    $db->statement('CREATE TABLE timezone_probes (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        stamp TIMESTAMP NULL, moment DATETIME NULL, calendar_date DATE NULL,
        default_stamp TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL)');

    $cases = [
        '2026-01-15T08:00:00Z', '2026-07-15T08:00:00Z', '2026-07-15T22:30:00Z',
        '2026-03-29T00:59:59Z', '2026-03-29T01:00:00Z',
        '2026-10-25T00:30:00Z', '2026-10-25T01:30:00Z',
    ];
    foreach ($cases as $index => $iso) {
        $clock = CarbonImmutable::parse($iso);
        Date::setTestNow($clock);
        try {
            $input = $index % 2 ? Carbon::instance($clock)->setTimezone('Europe/Budapest')
                : $clock->setTimezone('Europe/Budapest');
            $snapshot = $input->format('c');
            $normalized = BusinessTime::utc($input);
            $probe = TimezoneProbe::create(['stamp' => $normalized, 'moment' => $normalized, 'calendar_date' => '2026-07-15'])->fresh();
            timeCheck($probe->stamp->timestamp === $clock->timestamp, 'TIMESTAMP körbeírás hibás.');
            timeCheck($probe->moment->timestamp === $clock->timestamp, 'DATETIME körbeírás hibás.');
            timeCheck($probe->calendar_date->format('Y-m-d') === '2026-07-15', 'A DATE eltolódott.');
            timeCheck($probe->created_at->timestamp === $clock->timestamp && $probe->updated_at->timestamp === $clock->timestamp,
                'Az Eloquent automatikus időbélyege hibás.');
            timeCheck($input->format('c') === $snapshot, 'A bemeneti Carbon megváltozott.');
            $json = json_decode($probe->toJson(), true, flags: JSON_THROW_ON_ERROR);
            timeCheck(CarbonImmutable::parse($json['stamp'])->timestamp === $clock->timestamp
                && CarbonImmutable::parse($json['moment'])->timestamp === $clock->timestamp, 'A JSON időpillanata hibás.');
            timeCheck((int) $db->selectOne('SELECT UNIX_TIMESTAMP(stamp) AS epoch FROM timezone_probes WHERE id = ?', [$probe->id])->epoch
                === $clock->timestamp, 'A belső TIMESTAMP epoch hibás.');
            $probe->moment = $normalized->addSecond();
            Date::setTestNow($clock->addSecond());
            $probe->save();
            timeCheck($probe->fresh()->updated_at->timestamp === $clock->timestamp + 1, 'Az updated_at nem UTC.');
        } finally { Date::setTestNow(); }
    }

    // Real SQL time, independent of Carbon's test clock and both audited useCurrent() defaults.
    $default = $db->selectOne('SELECT default_stamp, UTC_TIMESTAMP() AS utc_now FROM timezone_probes ORDER BY id DESC LIMIT 1');
    timeCheck(abs(CarbonImmutable::parse($default->default_stamp, 'UTC')->timestamp
        - CarbonImmutable::parse($default->utc_now, 'UTC')->timestamp) < 10, 'A CURRENT_TIMESTAMP default nem UTC.');
    $local = Carbon::parse('2026-07-15T10:00:00+02:00');
    timeCheck($db->prepareBindings([$local])[0] === '2026-07-15 10:00:00', 'A SQL binding szerződése megváltozott.');
    timeCheck($db->prepareBindings([BusinessTime::utc($local)])[0] === '2026-07-15 08:00:00', 'Hiányzik az explicit UTC-normalizálás.');
    timeCheck(PlanningTime::parse('2026-07-15T10:00:00+02:00', 'date', 'Hibás időpont.')->timestamp
        === CarbonImmutable::parse('2026-07-15T08:00:00Z')->timestamp, 'A PlanningTime offset-szerződése sérült.');
    timeCheck(TimezoneProbe::where('stamp', '2026-10-25 00:30:00')->count() === 1
        && TimezoneProbe::where('stamp', '2026-10-25 01:30:00')->count() === 1, 'Az őszi két időpillanat összekeveredett.');
    foreach (['2026-03-29', '2026-10-25'] as $date) {
        $dst = BusinessTime::range($date, $date);
        timeCheck(TimezoneProbe::where('stamp', '>=', $dst['start'])->where('stamp', '<', $dst['end'])->count() === 2,
            'A DST-nap UTC-határaival végzett MySQL-lekérdezés hibás.');
    }

    $range = BusinessTime::range('2026-07-16', '2026-07-16');
    foreach ([$range['start']->subSecond(), $range['start'], $range['end']->subSecond(), $range['end']] as $time) {
        $db->table('timezone_probes')->insert(['stamp' => $time, 'moment' => $time]);
    }
    timeCheck($db->table('timezone_probes')->where('stamp', '>=', $range['start'])->where('stamp', '<', $range['end'])->count() === 3,
        'A félig nyitott budapesti dátumszűrés hibás.'); // Two boundary probes + July 15 22:30Z.
    DB::disconnect();
    DB::reconnect();
    timeCheck(DB::connection()->selectOne('SELECT @@session.time_zone AS zone')->zone === '+00:00', 'Az újracsatlakozás nem UTC.');

    config(['database.connections.time_split' => array_replace($config, [
        'read' => ['host' => $config['host']], 'write' => ['host' => $config['host']],
    ])]);
    foreach ([false, true] as $reconnect) {
        if ($reconnect) DB::reconnect('time_split');
        $split = DB::connection('time_split');
        assertTimeDatabase($split, $name);
        timeCheck($split->getReadPdo()->query('SELECT @@session.time_zone')->fetchColumn() === '+00:00',
            'A külön olvasási PDO nem UTC.');
        timeCheck($split->getPdo()->query('SELECT @@session.time_zone')->fetchColumn() === '+00:00',
            'A külön írási PDO nem UTC.');
    }

    config(['database.connections.time_system' => array_replace($config, ['timezone' => 'SYSTEM'])]);
    $system = DB::connection('time_system');
    assertTimeDatabase($system, $name);
    $expectedEpoch = (int) $system->selectOne("SELECT UNIX_TIMESTAMP('2026-01-15 08:00:00') AS epoch")->epoch;
    $id = $system->table('timezone_probes')->insertGetId(['stamp' => '2026-01-15 08:00:00', 'moment' => '2026-01-15 08:00:00']);
    $read = DB::connection()->table('timezone_probes')->where('id', $id)->first();
    timeCheck(CarbonImmutable::parse($read->stamp, 'UTC')->timestamp === $expectedEpoch, 'A SYSTEM → UTC kontroll nem ugyanazt a belső pillanatot őrizte.');
    timeCheck($read->moment === '2026-01-15 08:00:00', 'A DATETIME kontroll eltolódott.');
    echo 'SYSTEM → UTC kontroll: TIMESTAMP '.$read->stamp.'; DATETIME '.$read->moment.".\n";

    // A surviving legacy worker can misinterpret a newly UTC-written token deadline.
    // Demonstration only: no parallel compatibility layer is added to the application.
    $deadlineId = DB::connection()->table('timezone_probes')->insertGetId(['stamp' => '2026-07-15 09:00:00']);
    $utcDeadline = DB::connection()->table('timezone_probes')->where('id', $deadlineId)->value('stamp');
    $legacyDeadline = $system->table('timezone_probes')->where('id', $deadlineId)->value('stamp');
    $reference = CarbonImmutable::parse('2026-07-15T10:00:00Z');
    timeCheck($reference->gte(CarbonImmutable::parse($utcDeadline, 'UTC')), 'Az UTC-ben lejárt határidő újra érvényessé vált.');
    timeCheck((int) $system->selectOne('SELECT UNIX_TIMESTAMP(stamp) AS epoch FROM timezone_probes WHERE id = ?', [$deadlineId])->epoch
        === CarbonImmutable::parse('2026-07-15T09:00:00Z')->timestamp, 'A két kapcsolat nem ugyanazt a belső határidőt olvasta.');
    echo 'Új UTC-határidő: '.$utcDeadline.'; régi SYSTEM-olvasó: '.$legacyDeadline
        .'; 10:00Z-kor tévesen érvényesnek látná: '.($reference->lt(CarbonImmutable::parse($legacyDeadline, 'UTC')) ? 'igen' : 'nem').".\n";
    timeCheck(DB::connection()->selectOne('SELECT @@global.time_zone AS zone')->zone === $globalZone, 'A globális zóna megváltozott.');

    $childEnv = [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $name, 'DB_URL' => '', 'DB_UTC_READY' => false,
        'DB_HOST' => $config['host'], 'DB_PORT' => (string) $config['port'],
        'DB_USERNAME' => $config['username'], 'DB_PASSWORD' => $config['password'], 'DB_SOCKET' => $config['unix_socket'] ?? '',
        'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        'BCRYPT_ROUNDS' => '4', 'INVENTORY_TIME_TEST_DATABASE' => $name,
        // Never allow PHPUnit to inherit a normal application configuration cache.
        'APP_CONFIG_CACHE' => $cacheRelative.'/phpunit-config.php',
    ];
    mkdir($cacheDirectory, 0700);
    // Laravel's cache-path resolver expects a relative path on Windows drive-letter paths.
    $cachedEnv = array_replace($childEnv, ['APP_CONFIG_CACHE' => $cacheRelative.'/config.php']);
    // Missing and obsolete false gates both produce UTC; cached workers and reconnect stay UTC.
    $cacheSteps = [
        [[PHP_BINARY, 'artisan', 'config:cache'], $cachedEnv],
        [[PHP_BINARY, __FILE__, '--cached', $name], array_replace($cachedEnv, ['DB_UTC_READY' => 'false'])],
        [[PHP_BINARY, 'artisan', 'config:cache'], array_replace($cachedEnv, ['DB_UTC_READY' => 'false'])],
        [[PHP_BINARY, __FILE__, '--cached', $name], array_replace($cachedEnv, ['DB_UTC_READY' => 'true'])],
    ];
    foreach ($cacheSteps as [$command, $environment]) {
        $process = new Process($command, base_path(), $environment);
        $process->setTimeout(60);
        $process->mustRun();
        echo $process->getOutput();
    }
    echo "MySQL időzóna: {$checks} ellenőrzés sikeres.\n";
    // Existing security and planning regressions, with full migrations only in the owned schema.
    $filter = '/(?:BusinessTimeStorageTest|BusinessTimeSecurityTest|AuthenticationTest|SessionRegistryTest|SessionTimeoutTest|ProfileSessionsTest|MfaTest|MfaLifecycleEdgeTest|PasswordResetTest|PasswordConfirmationTest|EmailVerificationTest|AccountLifecycleTest|ShipmentPlanningTest|TransferIntentWorkflowTest)::test_/';
    if (in_array('--business-time', $argv, true)) {
        $filter = '/(?:TimezoneUxTest|BusinessTimeIntegrationTest|LogisticsListingTest|ReturnQualityListingTest|DashboardOverviewTest|MovementListingTest|ProductAnalysisTest|PartnerAnalysisTest|SessionTimeoutPresentationTest|ProfileSessionsTest|ExportPdfTest|ReportPdfTest|ShipmentPlanningTest|TransferIntentWorkflowTest)::test_/';
    }
    if (in_array('--timezone-ux', $argv, true)) {
        $filter = '/(?:ShipmentArrivalWarningsTest|ShipmentDepartureDelayTest|ShipmentPlanningTest|TimezoneUxTest|DashboardOverviewTest|ShipmentPlanningPagesTest)::test_/';
    }
    if (in_array('--final-regression', $argv, true)) {
        // The SQLite-only late-receipt trigger remains covered by the full SQLite suite.
        // All other receiving cases run here, including real partial/full receipts.
        $classes = 'BusinessTime.*Test|TimeConfigurationTest|ShipmentArrivalWarningsTest|ShipmentDepartureDelayTest|TimezoneUxTest'
            .'|AuthenticationTest|SessionRegistryTest|SessionTimeoutTest|SessionTimeoutPresentationTest|ProfileSessionsTest|MfaTest|MfaLifecycleEdgeTest|PasswordResetTest|PasswordConfirmationTest|EmailVerificationTest|AccountLifecycleTest'
            .'|LogisticsListingTest|ReturnQualityListingTest|DashboardOverviewTest|MovementListingTest|ProductAnalysisTest|PartnerAnalysisTest'
            .'|.*PdfTest|LoadingPlanPdfOptionsTest|PdfPrintLayoutTest|PdfSignatureLayoutTest'
            .'|InventoryMetricsTest|WarehouseStockAvailabilityTest|InventoryWorkflowTest|MovementSafetyTest|MovementReturnTest|ReturnQualityTest|TransferStockReservationTest'
            .'|ShipmentPlanningTest|ShipmentPlanningPagesTest|ShipmentCargoPreparationTest|ShipmentCargoDemoSeederTest|ShipmentReceiptStockProtectionTest|ShipmentReceivingTest|TransferIntentWorkflowTest';
        $filter = '/^(?!.*::test_late_receipt_failure_rolls_back_stock_transit_audit_and_versions)(?:.*\\\\)?(?:'.$classes.')::test_/';
    }
    $process = new Process([PHP_BINARY, 'vendor/phpunit/phpunit/phpunit', '--configuration', 'phpunit.xml',
        '--bootstrap', __DIR__.'/timezone-bootstrap.php', '--filter', $filter, '--colors=never', '--fail-on-risky'], base_path(), $childEnv);
    $process->setTimeout(600);
    $exit = $process->run(static function ($type, $output) { echo $output; });
} catch (Throwable $e) {
    // Connection exceptions can contain secrets/DSNs. Print only safe assertion text.
    fwrite(STDERR, $e instanceof \Illuminate\Database\QueryException ? 'MySQL-lekérdezési hiba; kód: '.$e->getCode().PHP_EOL
        : get_class($e).': '.$e->getMessage().PHP_EOL);
} finally {
    Date::setTestNow();
    foreach (['time_test', 'time_system', 'time_split'] as $connection) DB::disconnect($connection);
    if (is_file($cacheDirectory.DIRECTORY_SEPARATOR.'config.php')) unlink($cacheDirectory.DIRECTORY_SEPARATOR.'config.php');
    if (is_dir($cacheDirectory)) rmdir($cacheDirectory);
    if ($created && $name !== $normalDatabase && preg_match('/^inventory_time_test_[a-f0-9]{16}$/D', $name)
        && $admin->getConfig('database') === null && $admin->selectOne('SELECT DATABASE() AS db')->db === null) {
        $admin->statement("DROP DATABASE `{$name}`");
        echo "Saját izolált időzóna-tesztséma és konfigurációcache eltávolítva.\n";
    }
}
exit($exit);
