<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if ($app->configurationIsCached()) throw new RuntimeException('A listateszt nem használhat gyorsítótárazott alkalmazáskonfigurációt.');
$database = 'inventory_listing_test_'.bin2hex(random_bytes(8));
$config = config('database.connections.mysql');
if (!in_array($config['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
    throw new RuntimeException('A listateszt kizárólag helyi MySQL-kiszolgálón futhat.');
}
$config['database'] = null;
$config['url'] = null;
config(['database.connections.listing_admin' => $config]);
$admin = DB::connection('listing_admin');
$created = false;
$exitCode = 1;
try {
    $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $classes = 'MasterListUxTest|Product(Listing|ListBehavior)Test|StockListTest|StockListingTest|'
        .'MovementListingTest|TransferListTest|WarehouseTaskSortingTest|ShipmentPlanningPagesTest|'
        .'Category(Management|QuickAccess)Test|Partner(Management|ArchiveAndDuplicates)Test|'
        .'WarehouseManagementTest|WarehouseStorageDesignerTest|WarehouseLoadVerificationPageTest|'
        .'WarehouseRelocationTest|UserManagementTest|VehicleRegistryLifecycleTest|ReturnQualityListingTest|'
        .'TransferIntentPagesTest|LogisticsListingTest|TransferListSuggestionsTest|ManualReceiptTest';
    // Run query regressions, not SQLite-only audit-failure triggers or unrelated business-command fixtures.
    $filter = '/(?:(?:'.$classes.')::test_[a-z0-9_]*(list|sort|search|filter|paginat|suggest|page|column|context|ties|numeric|queue)|(?:PartnerAnalysisPdfTest|ProductAnalysisPdfTest|StockAnalysisPdfTest|PdfSignatureLayoutTest|NavigationPdfPresentationTest|WarehouseInventoryPdfTest|ExportPdfTest|LeadershipCatalogAuthorizationTest|BusinessReadAuthorizationTest|BusinessWriteAuthorizationTest|UserModulePresentationTest|RoleOverviewTest|AccessOverviewTest|PartnerCoverageTest|PartnerAnalysisTest|ProductAnalysisTest|ProductAnalysisRenderingTest|StockAnalysisTest|InventoryMetricsTest|CategoryStatisticsTest|CategoryAnalyticsTest|ReportPdfTest|WorksheetPdfTest|PdfConfigurationTest|PdfPrintLayoutTest)::test_|UserManagementTest::test_(?!audit_failure)[a-z0-9_]+)/';
    // The new profile's SQL predicates are also checked on MySQL, in their own disposable database.
    if(in_array('--profile-sessions',$argv,true))$filter='/ProfileSessionsTest::test_/';
    if(in_array('--session-timeouts',$argv,true))$filter='/SessionTimeoutTest::test_/';
    $process = new Process([PHP_BINARY, base_path('vendor/phpunit/phpunit/phpunit'), '--configuration', base_path('phpunit.xml'),
        '--bootstrap', __DIR__.'/listings-bootstrap.php', '--filter', $filter, '--colors=never'], base_path(), [
        'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'BCRYPT_ROUNDS' => '4',
        'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database, 'DB_URL' => '',
        'DB_HOST' => $config['host'], 'DB_PORT' => (string) $config['port'],
        'DB_USERNAME' => $config['username'], 'DB_PASSWORD' => $config['password'],
        'DB_SOCKET' => $config['unix_socket'] ?? '', 'DB_CHARSET' => 'utf8mb4', 'DB_COLLATION' => 'utf8mb4_unicode_ci',
        'INVENTORY_LISTING_TEST_DATABASE' => $database,
    ]);
    $process->setTimeout(600);
    $exitCode = $process->run(static function ($type, $output) { echo $output; });
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
} finally {
    DB::disconnect('listing_admin');
    if ($created && preg_match('/^inventory_listing_test_[a-f0-9]{16}$/D', $database)) {
        $admin->statement("DROP DATABASE `{$database}`");
        echo "Isolated listing database removed.\n";
    }
}
exit($exitCode);
