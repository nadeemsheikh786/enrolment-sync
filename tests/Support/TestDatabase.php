<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

use EnrolmentSync\Application\Port\DatabaseUnavailable;
use EnrolmentSync\Infrastructure\Postgres\DatabaseConfig;
use EnrolmentSync\Infrastructure\Postgres\PdoConnectionFactory;
use EnrolmentSync\Infrastructure\Postgres\PgSchemaInstaller;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Connection settings for integration tests, from TEST_DB_* environment variables.
 * Without a reachable database the tests are skipped, unless REQUIRE_DB=1 (CI), where they fail.
 */
final class TestDatabase
{
    public static function config(): DatabaseConfig
    {
        return new DatabaseConfig(
            host: self::env('TEST_DB_HOST', self::env('DB_HOST', '127.0.0.1')),
            port: (int) self::env('TEST_DB_PORT', '5432'),
            database: self::env('TEST_DB_NAME', 'sync_test'),
            user: self::env('DB_APP_USER', 'sync_app'),
            password: self::env('DB_APP_PASSWORD', 'app-local'),
            lockTimeoutMs: 2000,
        );
    }

    public static function migratorConfig(): DatabaseConfig
    {
        return self::config()->withUser(self::env('DB_MIGRATOR_USER', 'sync_migrator'), self::env('DB_MIGRATOR_PASSWORD', 'migrator-local'));
    }

    public static function appConnections(): PdoConnectionFactory
    {
        return new PdoConnectionFactory(self::config());
    }

    public static function migrator(TestCase $test): PDO
    {
        try {
            return (new PdoConnectionFactory(self::migratorConfig()))->connect();
        } catch (DatabaseUnavailable $e) {
            if (self::env('REQUIRE_DB', '0') === '1') {
                throw $e;
            }
            $test->markTestSkipped('PostgreSQL test database is not reachable (set TEST_DB_* or REQUIRE_DB=1).');
        }
    }

    public static function dropSchema(PDO $migrator): void
    {
        $migrator->exec('DROP TABLE IF EXISTS import_rows, import_runs, enrolments, people CASCADE');
    }

    public static function resetSchema(TestCase $test): PDO
    {
        $migrator = self::migrator($test);
        self::dropSchema($migrator);
        (new PgSchemaInstaller(new PdoConnectionFactory(self::migratorConfig()), self::config()->user, new RecordingLog()))->install();

        return $migrator;
    }

    public static function scalar(PDO $pdo, string $sql): string
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            throw new \RuntimeException('Query failed.');
        }
        $value = $statement->fetchColumn();

        return is_scalar($value) ? (string) $value : '';
    }

    private static function env(string $name, string $default): string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
