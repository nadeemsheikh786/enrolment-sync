<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Tests\Support\CliRunner;
use EnrolmentSync\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** End-to-end tests of the real bin/sync binary. */
final class CliTest extends TestCase
{
    private const SAMPLE = 'sample/enrolments_sample.csv';
    private PDO $migrator;

    protected function setUp(): void
    {
        $this->migrator = TestDatabase::resetSchema($this);
    }

    public function testDryRunJsonMatchesTheGoldenFileExactly(): void
    {
        $result = CliRunner::run(['import', '--file', self::SAMPLE, '--dry-run', '--format=json']);

        self::assertSame(1, $result['exit'], 'the sample has rejected rows');
        self::assertSame((string) file_get_contents(dirname(__DIR__) . '/Fixtures/enrolments_sample.golden.json'), $result['stdout']);
        self::assertSame(['rows'], array_keys((array) json_decode($result['stdout'], true)));
        self::assertStringContainsString('"batch_origin":"0ba22bdb"', $result['stderr'], 'logs go to stderr');
    }

    public function testDryRunWithNoSchemaGivesTheSameJson(): void
    {
        TestDatabase::dropSchema($this->migrator);

        $result = CliRunner::run(['import', '--file=' . self::SAMPLE, '--format', 'json', '--dry-run']);

        self::assertSame(1, $result['exit']);
        self::assertSame((string) file_get_contents(dirname(__DIR__) . '/Fixtures/enrolments_sample.golden.json'), $result['stdout']);
    }

    public function testApplyThenApplyAgainIsIdempotent(): void
    {
        $first = CliRunner::run(['import', '--file', self::SAMPLE, '--format=json']);
        $second = CliRunner::run(['import', '--file', self::SAMPLE, '--format=json']);

        self::assertSame(1, $first['exit']);
        $actions = array_count_values(CliRunner::actions($second['stdout']));
        self::assertSame(['unchanged' => 32, 'skip' => 2, 'conflict' => 2], $actions);
    }

    public function testCleanFileExitsWithZero(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'ok');
        file_put_contents($file, "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n"
            . "a@x.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");

        $result = CliRunner::run(['import', '--file', $file, '--dry-run']);
        unlink($file);

        self::assertSame(0, $result['exit']);
        self::assertStringContainsString('DRY RUN', $result['stdout']);
    }

    /** @return iterable<string, array{list<string>, int, string}> */
    public static function badInvocations(): iterable
    {
        yield 'no command' => [[], 2, 'No command given'];
        yield 'unknown command' => [['export'], 2, 'Unknown command'];
        yield 'missing --file' => [['import', '--dry-run'], 2, '--file is required'];
        yield '--file without value' => [['import', '--file'], 2, '--file needs a path'];
        yield 'unknown option' => [['import', '--file', self::SAMPLE, '--force'], 2, 'Unknown option "--force"'];
        yield 'bad format' => [['import', '--file', self::SAMPLE, '--format=xml'], 2, 'json or text'];
        yield 'repeated option' => [['import', '--file', 'a', '--file', 'b'], 2, 'more than 1 time'];
        yield 'missing file' => [['import', '--file', 'no/such.csv'], 2, 'does not exist'];
        yield 'directory' => [['import', '--file', 'sample'], 2, 'not a regular file'];
        yield 'create-schema extra argument' => [['create-schema', 'now'], 2, 'takes no arguments'];
    }

    /** @param list<string> $args */
    #[DataProvider('badInvocations')]
    public function testBadInvocationsGiveExitCodeAndMessage(array $args, int $exit, string $message): void
    {
        $result = CliRunner::run($args);

        self::assertSame($exit, $result['exit']);
        self::assertStringContainsString($message, $result['stderr']);
        self::assertSame('', $result['stdout'], 'nothing on stdout on error');
    }

    public function testMalformedCsvIsAFileError(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($file, "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n\"a@x.com,Ann\n");

        $result = CliRunner::run(['import', '--file', $file, '--dry-run', '--format=json']);
        unlink($file);

        self::assertSame(2, $result['exit']);
        self::assertStringContainsString('not closed', $result['stderr']);
        self::assertSame('', $result['stdout']);
    }

    public function testDatabaseDownGivesExitCode3WithASafeMessage(): void
    {
        $result = CliRunner::run(['import', '--file', self::SAMPLE, '--dry-run'], ['DB_PORT' => '1']);

        self::assertSame(3, $result['exit']);
        self::assertStringContainsString('Cannot connect to the database', $result['stderr']);
        self::assertStringNotContainsString('app-local', $result['stderr'], 'no password in output');
    }

    public function testMissingConfigurationGivesExitCode2(): void
    {
        $result = CliRunner::run(['import', '--file', self::SAMPLE, '--dry-run'], ['DB_HOST' => '']);

        self::assertSame(2, $result['exit']);
        self::assertStringContainsString('DB_HOST is not set', $result['stderr']);
    }
}
