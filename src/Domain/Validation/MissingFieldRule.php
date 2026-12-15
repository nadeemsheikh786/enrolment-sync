<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Validation;

use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Model\Role;
use EnrolmentSync\Domain\Model\Status;

/**
 * missing_field: a required field has no usable value.
 * - empty required field (ends_at is optional, decision D8)
 * - role or status outside the allowed list (decision D10)
 * - text field longer than the limit (decision D11)
 */
final class MissingFieldRule implements ValidationRule
{
    public const MAX_TEXT_LENGTH = 255;
    private const OPTIONAL = ['ends_at'];
    private const LENGTH_CHECKED = ['first_name', 'last_name', 'course_code'];

    public function check(RawRow $row): ?RuleViolation
    {
        foreach (RawRow::COLUMNS as $column) {
            if ($row->get($column) === '' && !in_array($column, self::OPTIONAL, true)) {
                return new RuleViolation(ReasonCode::MissingField, sprintf('%s is empty.', $column));
            }
        }

        foreach (self::LENGTH_CHECKED as $column) {
            if (mb_strlen($row->get($column), 'UTF-8') > self::MAX_TEXT_LENGTH) {
                return new RuleViolation(
                    ReasonCode::MissingField,
                    sprintf('%s is longer than %d characters.', $column, self::MAX_TEXT_LENGTH),
                );
            }
        }

        if (Role::tryFrom($row->get('role')) === null) {
            return new RuleViolation(
                ReasonCode::MissingField,
                sprintf('role "%s" is not one of: %s.', $row->get('role'), implode(', ', Role::values())),
            );
        }

        if (Status::tryFrom($row->get('status')) === null) {
            return new RuleViolation(
                ReasonCode::MissingField,
                sprintf('status "%s" is not one of: %s.', $row->get('status'), implode(', ', Status::values())),
            );
        }

        return null;
    }
}
