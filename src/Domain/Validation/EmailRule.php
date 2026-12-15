<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Validation;

use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Model\Email;
use EnrolmentSync\Domain\Model\RawRow;

final class EmailRule implements ValidationRule
{
    public function check(RawRow $row): ?RuleViolation
    {
        if (Email::isValid($row->get('email'))) {
            return null;
        }

        return new RuleViolation(ReasonCode::InvalidEmail, 'email is not a valid address.');
    }
}
