<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Model;

/**
 * 1 data row as read from the file, before validation.
 * Values are already text-normalised (trimmed, NFC, no control characters).
 */
final readonly class RawRow
{
    public const COLUMNS = [
        'email', 'first_name', 'last_name', 'course_code', 'role',
        'starts_at', 'ends_at', 'status', 'source_updated_at',
    ];

    /** @param array<string, string> $fields keyed by the names in COLUMNS */
    public function __construct(
        public int $line,
        public array $fields,
    ) {
    }

    public function get(string $column): string
    {
        return $this->fields[$column] ?? '';
    }
}
