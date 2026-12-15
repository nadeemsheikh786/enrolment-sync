<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Validation;

use EnrolmentSync\Domain\Classification\ReasonCode;

final readonly class RuleViolation
{
    public function __construct(
        public ReasonCode $reason,
        public string $detail,
    ) {
    }
}
