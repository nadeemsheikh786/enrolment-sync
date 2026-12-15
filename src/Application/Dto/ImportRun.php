<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Dto;

final readonly class ImportRun
{
    /** @param array<string, mixed> $summary */
    public function __construct(
        public string $id,
        public string $fileSha256,
        public string $status,
        public array $summary,
        public string $createdAt,
    ) {
    }
}
