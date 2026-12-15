<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Infrastructure\Postgres\PdoConnectionFactory;
use EnrolmentSync\Tests\Support\CliRunner;
use EnrolmentSync\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class ConcurrencyTest extends TestCase
{
    private const HEADER = "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n";
    private PDO $migrator;
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->migrator = TestDatabase::resetSchema($this);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    private function file(int $rows, string $status): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'con');
        $handle = fopen($file, 'wb');
        self::assertNotFalse($handle);
        fwrite($handle, self::HEADER);
        for ($i = 1; $i <= $rows; $i++) {
            fwrite($handle, "u$i@x.com,Ann,Lee,CS" . ($i % 5) . ",student,2026-03-01T09:00:00,,$status,2026-02-01T08:00:00\n");
        }
        fclose($handle);
        $this->files[] = $file;

        return $file;
    }

    public function testTwoImportsAtTheSameTimeRunOneAfterTheOther(): void
    {
        $file = $this->file(20_000, 'active');

        $a = CliRunner::start(['import', '--file', $file, '--format=json']);
        $b = CliRunner::start(['import', '--file', $file, '--format=json']);
        $resultA = CliRunner::wait($a);
        $resultB = CliRunner::wait($b);

        self::assertSame([0, 0], [$resultA['exit'], $resultB['exit']], $resultA['stderr'] . $resultB['stderr']);
        // The lock serialises them: 1 import creates every row, the other sees every row unchanged.
        $actions = [
            array_unique(CliRunner::actions($resultA['stdout'])),
            array_unique(CliRunner::actions($resultB['stdout'])),
        ];
        sort($actions);
        self::assertSame([['create'], ['unchanged']], array_map('array_values', $actions));
        self::assertSame(20_000, (int) TestDatabase::scalar($this->migrator, 'SELECT count(*) FROM enrolments'));
    }

    public function testBlockedImportFailsClearlyInsteadOfWaitingForever(): void
    {
        $holder = (new PdoConnectionFactory(TestDatabase::config()))->connect();
        $holder->beginTransaction();
        $holder->query('SELECT pg_advisory_xact_lock(732451001)');

        $result = CliRunner::run(['import', '--file', $this->file(10, 'active')], ['DB_LOCK_TIMEOUT_MS' => '500']);
        $holder->rollBack();

        self::assertSame(3, $result['exit']);
        self::assertStringContainsString('Another import is running', $result['stderr']);
        self::assertSame(0, (int) TestDatabase::scalar($this->migrator, 'SELECT count(*) FROM enrolments'));
    }

    public function testDryRunDoesNotWaitForTheLock(): void
    {
        $holder = (new PdoConnectionFactory(TestDatabase::config()))->connect();
        $holder->beginTransaction();
        $holder->query('SELECT pg_advisory_xact_lock(732451001)');

        $result = CliRunner::run(['import', '--file', $this->file(10, 'active'), '--dry-run'], ['DB_LOCK_TIMEOUT_MS' => '500']);
        $holder->rollBack();

        self::assertSame(0, $result['exit'], $result['stderr']);
    }

    public function testFailureInTheMiddleRollsBackEverything(): void
    {
        CliRunner::run(['import', '--file', $this->file(100, 'active')]);
        // Make the next write fail half way: a CHECK that rejects 'suspended' for 1 course.
        $this->migrator->exec("ALTER TABLE enrolments ADD CONSTRAINT test_block CHECK (NOT (status = 'suspended' AND course_code = 'CS3'))");

        $result = CliRunner::run(['import', '--file', $this->file(100, 'suspended')]);

        self::assertSame(3, $result['exit']);
        self::assertSame(0, (int) TestDatabase::scalar($this->migrator, "SELECT count(*) FROM enrolments WHERE status = 'suspended'"));
        self::assertStringNotContainsString('@x.com', $result['stderr'], 'emails are masked in logs');
    }
}
