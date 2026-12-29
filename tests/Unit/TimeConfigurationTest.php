<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class TimeConfigurationTest extends TestCase
{
    public static function flags(): array
    {
        return [['false'], [''], ['unexpected'], ['true'], [false]];
    }

    #[DataProvider('flags')]
    public function test_mysql_and_mariadb_are_always_utc_with_missing_or_obsolete_gate(string|false $flag): void
    {
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; require "bootstrap/app.php"; $c=require "config/database.php"; echo json_encode([$c["connections"]["mysql"]["timezone"], $c["connections"]["mariadb"]["timezone"], isset($c["connections"]["sqlite"]["timezone"])]);'],
            dirname(__DIR__, 2), ['DB_UTC_READY' => $flag, 'DB_URL' => '']);
        $process->mustRun();
        self::assertSame(['+00:00', '+00:00', false], json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_database_url_cannot_silently_override_the_enabled_utc_convention(): void
    {
        foreach (['SYSTEM', '%2B01%3A00', '%2B00%3A00'] as $zone) {
            $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; require "bootstrap/app.php"; try {require "config/database.php"; echo "ok";} catch (LogicException $e) {echo "blocked";}'],
                dirname(__DIR__, 2), ['DB_CONNECTION' => 'mysql', 'DB_UTC_READY' => 'false', 'DB_URL' => 'mysql://localhost/example?timezone='.$zone]);
            $process->mustRun();
            self::assertSame($zone === '%2B00%3A00' ? 'ok' : 'blocked', $process->getOutput());
        }
    }

    public static function connectionOverrides(): array
    {
        return [
            ['read[timezone]=SYSTEM', 'blocked'],
            ['write[timezone]=SYSTEM', 'blocked'],
            ['read[timezone]=%2B01%3A00', 'blocked'],
            ['write[timezone]=%2B00%3A00', 'ok'],
            ['read[0][timezone]=SYSTEM', 'blocked'],
            ['read[timezone][]=SYSTEM', 'blocked'],
        ];
    }

    public function test_mysql_guard_rejects_an_inherited_normal_config_cache_before_connecting(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'try { require "tests/Integration/timezone-bootstrap.php"; echo "unsafe"; } catch (RuntimeException $e) { echo $e->getMessage(); }'],
            dirname(__DIR__, 2), ['DB_UTC_READY' => 'false', 'DB_URL' => '', 'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'inventory_time_test_0123456789abcdef', 'INVENTORY_TIME_TEST_DATABASE' => 'inventory_time_test_0123456789abcdef',
                'APP_CONFIG_CACHE' => 'bootstrap/cache/config.php']);
        $process->mustRun();
        self::assertSame('A PHPUnit nem használhat meglévő vagy más környezethez tartozó konfigurációcache-t.', $process->getOutput());
    }

    #[DataProvider('connectionOverrides')]
    public function test_read_write_url_options_cannot_bypass_utc(string $query, string $expected): void
    {
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; require "bootstrap/app.php"; try {require "config/database.php"; echo "ok";} catch (LogicException $e) {echo "blocked";}'],
            dirname(__DIR__, 2), ['DB_CONNECTION' => 'mysql', 'DB_UTC_READY' => 'false', 'DB_URL' => 'mysql://localhost/example?'.$query]);
        $process->mustRun();
        self::assertSame($expected, $process->getOutput());
    }
    public function test_mysql_url_requires_the_correct_connection_template(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; require "bootstrap/app.php"; try {require "config/database.php"; echo "unsafe";} catch (LogicException $e) {echo "blocked";}'],
            dirname(__DIR__, 2), ['DB_CONNECTION' => 'sqlite', 'DB_UTC_READY' => 'false', 'DB_URL' => 'mysql://localhost/example']);
        $process->mustRun();
        self::assertSame('blocked', $process->getOutput());
    }

}
