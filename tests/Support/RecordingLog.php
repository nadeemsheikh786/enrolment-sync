<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

use EnrolmentSync\Application\Port\ImportLog;

/** Test double: keeps log entries in memory. */
final class RecordingLog implements ImportLog
{
    /** @var list<array{level: string, event: string, context: array<string, scalar|null>}> */
    public array $entries = [];

    public function info(string $event, array $context = []): void
    {
        $this->entries[] = ['level' => 'info', 'event' => $event, 'context' => $context];
    }

    public function warning(string $event, array $context = []): void
    {
        $this->entries[] = ['level' => 'warning', 'event' => $event, 'context' => $context];
    }

    public function error(string $event, array $context = []): void
    {
        $this->entries[] = ['level' => 'error', 'event' => $event, 'context' => $context];
    }

    /** @return list<string> */
    public function events(): array
    {
        return array_map(static fn (array $entry): string => $entry['event'], $this->entries);
    }
}
