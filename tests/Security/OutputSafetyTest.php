<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Security;

use DateTimeImmutable;
use EnrolmentSync\Application\InvalidImportFile;
use EnrolmentSync\Application\Port\TokenCheck;
use EnrolmentSync\Infrastructure\Report\RejectsCsvWriter;
use EnrolmentSync\Infrastructure\Security\HmacPreviewTokenIssuer;
use EnrolmentSync\Infrastructure\Security\PathGuard;
use EnrolmentSync\Infrastructure\System\JsonLog;
use EnrolmentSync\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OutputSafetyTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function formulas(): iterable
    {
        yield 'equals' => ['=HYPERLINK("http://evil","x")'];
        yield 'plus' => ['+1+1'];
        yield 'minus' => ['-2+3'];
        yield 'at' => ['@SUM(A1)'];
        yield 'tab' => ["\t=1"];
        yield 'carriage return' => ["\r=1"];
    }

    #[DataProvider('formulas')]
    public function testFormulaCellsInRejectsCsvAreNeutralised(string $value): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertNotFalse($stream);
        (new RejectsCsvWriter())->write($stream, [['line' => 1, 'reason' => 'invalid_email', 'detail' => '', 'raw' => ['email' => $value, 'first_name' => 'Ann']]]);
        rewind($stream);
        $lines = explode("\n", (string) stream_get_contents($stream));
        $row = str_getcsv($lines[1] . (str_contains($value, "\r") ? '' : ''), ',', '"', '');

        self::assertSame("'" . $value, $row[3]);
        self::assertSame('Ann', $row[4], 'normal cells are unchanged');
    }

    public function testTokenRules(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2026-12-15T10:00:00Z'));
        $issuer = new HmacPreviewTokenIssuer(str_repeat('k', 32), 15, $clock);
        $token = $issuer->issue('run-1', 'sha-a');

        self::assertSame(TokenCheck::Valid, $issuer->verify($token, 'run-1', 'sha-a'));
        self::assertSame(TokenCheck::Invalid, $issuer->verify($token, 'run-2', 'sha-a'), 'other run');
        self::assertSame(TokenCheck::Invalid, $issuer->verify($token, 'run-1', 'sha-b'), 'other file');
        self::assertSame(TokenCheck::Invalid, $issuer->verify('garbage', 'run-1', 'sha-a'));
        self::assertSame(TokenCheck::Invalid, (new HmacPreviewTokenIssuer(str_repeat('x', 32), 15, $clock))->verify($token, 'run-1', 'sha-a'), 'other secret');

        $clock->now = new DateTimeImmutable('2026-12-15T10:16:00Z');
        self::assertSame(TokenCheck::Expired, $issuer->verify($token, 'run-1', 'sha-a'));
    }

    /** @return iterable<string, array{string}> */
    public static function escapes(): iterable
    {
        yield 'dot dot' => ['../outside.csv'];
        yield 'absolute outside' => ['/etc/passwd'];
        yield 'nested dot dot' => ['sub/../../outside.csv'];
        yield 'symlink out' => ['link.csv'];
        yield 'null byte' => ["ok.csv\0.txt"];
        yield 'directory' => ['sub'];
    }

    #[DataProvider('escapes')]
    public function testPathGuardKeepsMcpPathsInsideTheBaseFolder(string $path): void
    {
        $base = sys_get_temp_dir() . '/pg-' . bin2hex(random_bytes(4));
        mkdir($base . '/sub', 0700, true);
        file_put_contents($base . '/ok.csv', 'x');
        file_put_contents(dirname($base) . '/outside.csv', 'x');
        symlink('/etc/hostname', $base . '/link.csv');

        try {
            self::assertSame(realpath($base . '/ok.csv'), (new PathGuard($base))->resolve('ok.csv'));
            $this->expectException(InvalidImportFile::class);
            (new PathGuard($base))->resolve($path);
        } finally {
            exec('rm -rf ' . escapeshellarg($base));
        }
    }

    public function testLogMasksEveryEmailAndDropsDetailLines(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertNotFalse($stream);
        (new JsonLog($stream))->error('db.error', [
            'message' => "duplicate key for john.smith@example.com\nDETAIL: Key (email)=(john.smith@example.com, Secret Name)",
        ]);
        rewind($stream);
        $line = (string) stream_get_contents($stream);

        self::assertStringNotContainsString('john.smith@example.com', $line);
        self::assertStringNotContainsString('Secret Name', $line);
        self::assertStringContainsString('j***@example.com', $line);
    }
}
