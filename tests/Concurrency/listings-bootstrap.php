<?php

// PHPUnit must be bound to the disposable database before any RefreshDatabase hook runs.
$database = getenv('INVENTORY_LISTING_TEST_DATABASE');
if (!is_string($database) || !preg_match('/^inventory_listing_test_[a-f0-9]{16}$/D', $database)
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_DATABASE') !== $database || getenv('DB_URL') !== '') {
    throw new RuntimeException('A MySQL-listateszt kizárólag a futtató saját, elkülönített adatbázisát használhatja.');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
