<?php

// Runs before any RefreshDatabase hook. Never permit the local application schema here.
$name = getenv('INVENTORY_TIME_TEST_DATABASE');
if (!is_string($name) || !preg_match('/^inventory_time_test_[a-f0-9]{16}$/D', $name)
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_DATABASE') !== $name
    || getenv('DB_URL') !== '') {
    throw new RuntimeException('Az időzónateszt kizárólag saját, elkülönített UTC-adatbázison futhat.');
}
$expectedCache = 'storage/framework/inventory-time-'.substr($name, strlen('inventory_time_test_')).'/phpunit-config.php';
if (getenv('APP_CONFIG_CACHE') !== $expectedCache
    || is_file(dirname(__DIR__, 2).'/'.$expectedCache)) {
    throw new RuntimeException('A PHPUnit nem használhat meglévő vagy más környezethez tartozó konfigurációcache-t.');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
// Verify the real connector without installing Laravel's HTTP error handlers before PHPUnit.
// Tests will bootstrap their own application normally, preserving handler ownership.
new \Illuminate\Foundation\Application(dirname(__DIR__, 2));
$configuration = require dirname(__DIR__, 2).'/config/database.php';
$connection = (new \Illuminate\Support\ConfigurationUrlParser)->parseConfiguration($configuration['connections']['mysql']);
$pdo = (new \Illuminate\Database\Connectors\MySqlConnector)->connect($connection);
if ($connection['driver'] !== 'mysql' || $connection['database'] !== $name
    || $pdo->query('SELECT DATABASE()')->fetchColumn() !== $name
    || $pdo->query('SELECT @@session.time_zone')->fetchColumn() !== '+00:00') {
    throw new RuntimeException('A tényleges MySQL-célkapcsolat nem a saját UTC-tesztséma.');
}
$pdo = null;
