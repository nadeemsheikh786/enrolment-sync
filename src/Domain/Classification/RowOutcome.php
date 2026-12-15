<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Classification;

/** The classification of 1 data row. */
final readonly class RowOutcome
{
    public function __construct(
        public int $line,
        public Action $action,
        public ReasonCode $reason,
        public string $detail = '',
    ) {
    }
}
