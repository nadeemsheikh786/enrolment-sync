<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\System;

use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Domain\Model\Email;

/**
 * 1 JSON object per line, to stderr by default (stdout stays clean for --format=json).
 * Privacy: every email address in any value is masked (j***@example.com), and only the
 * first line of a message is kept (PostgreSQL puts row values in its DETAIL lines).
 */
final class JsonLog implements ImportLog
{
    private const LEVELS = ['error' => 3, 'warning' => 2, 'info' => 1];
    private const EMAIL_PATTERN = '/[^\s@,;"\'()<>]+@[^\s@,;"\'()<>]+/u';

    /** @var resource */
    private $stream;

    /** @param resource|null $stream */
    public function __construct($stream = null, private readonly string $minLevel = 'info')
    {
        // Not the STDERR constant: PHP defines it only in the CLI, not in the web server (see notes/ai-log.md).
        $this->stream = $stream ?? fopen('php://stderr', 'wb') ?: throw new \RuntimeException('Cannot open stderr.');
    }

    public function info(string $event, array $context = []): void
    {
        $this->write('info', $event, $context);
    }

    public function warning(string $event, array $context = []): void
    {
        $this->write('warning', $event, $context);
    }

    public function error(string $event, array $context = []): void
    {
        $this->write('error', $event, $context);
    }

    /** @param array<string, scalar|null> $context */
    private function write(string $level, string $event, array $context): void
    {
        if (self::LEVELS[$level] < (self::LEVELS[$this->minLevel] ?? 1)) {
            return;
        }
        $entry = ['time' => gmdate('Y-m-d\TH:i:s\Z'), 'level' => $level, 'event' => $event, 'batch_origin' => '0ba22bdb'];
        foreach ($context as $key => $value) {
            $entry[$key] = is_string($value) ? self::clean($value) : $value;
        }
        fwrite($this->stream, json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
    }

    private static function clean(string $value): string
    {
        $firstLine = strtok($value, "\n");
        $value = $firstLine === false ? '' : $firstLine;

        return (string) preg_replace_callback(self::EMAIL_PATTERN, static fn (array $m): string => Email::mask($m[0]), $value);
    }
}
