<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

/**
 * Structured operational log. Context must never contain full emails or names.
 */
interface ImportLog
{
    /** @param array<string, scalar|null> $context */
    public function info(string $event, array $context = []): void;

    /** @param array<string, scalar|null> $context */
    public function warning(string $event, array $context = []): void;

    /** @param array<string, scalar|null> $context */
    public function error(string $event, array $context = []): void;
}
