<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Tests\Support\CliRunner;
use EnrolmentSync\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The brief's memory requirement: 200,000 rows with memory_limit=128M.
 * Slow (about 1 minute), so it is in the "performance" group: phpunit --group performance.
 */
#[Group('performance')]
final class LargeFileTest extends TestCase
{
    public function testTwoHundredThousandRowsWithin128Megabytes(): void
    {
        TestDatabase::resetSchema($this);
        $file = (string) tempnam(sys_get_temp_dir(), 'large');
        $root = dirname(__DIR__, 2);
        exec(sprintf('%s %s %s 200000 2>/dev/null', PHP_BINARY, escapeshellarg($root . '/scripts/generate-large-csv.php'), escapeshellarg($file)));

        $result = CliRunner::run(['import', '--file', $file, '--format=json']);
        $again = CliRunner::run(['import', '--file', $file, '--format=json']);
        unlink($file);

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertSame(200_000, count(CliRunner::actions($result['stdout'])));
        self::assertMatchesRegularExpression('/"peak_memory_mb":(\d|[1-9]\d|1[01]\d)(\.\d)?[,}]/', $result['stderr'], 'peak memory under 120 MB');
        self::assertNotContains('create', CliRunner::actions($again['stdout']), 'second import creates nothing');
        self::assertNotContains('update', CliRunner::actions($again['stdout']), 'second import updates nothing');
    }
}
