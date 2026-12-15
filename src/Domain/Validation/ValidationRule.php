<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Validation;

use EnrolmentSync\Domain\Model\RawRow;

/**
 * 1 validation rule. A new rule is a new class added to the RuleChain (open/closed principle).
 */
interface ValidationRule
{
    /** Returns null when the row passes this rule. */
    public function check(RawRow $row): ?RuleViolation;
}
