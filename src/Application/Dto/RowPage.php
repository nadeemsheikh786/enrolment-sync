<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Dto;

final readonly class RowPage
{
    /** @param list<array{line: int, action: string, reason: string, detail: string, raw: array<string, string>}> $rows */
    public function __construct(
        public array $rows,
        public int $total,
        public int $page,
        public int $perPage,
    ) {
    }
}
