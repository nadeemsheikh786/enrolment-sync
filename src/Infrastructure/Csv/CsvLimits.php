<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Csv;

final readonly class CsvLimits
{
    public function __construct(
        public int $maxRows = 500_000,
        public int $maxRecordBytes = 65_536,
    ) {
    }
}
