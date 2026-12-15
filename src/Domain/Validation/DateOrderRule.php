<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Validation;

use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Normalisation\LocalDateTimeParser;

/** ends_before_start: equal start and end is valid (decision D9). Runs after DateRule. */
final class DateOrderRule implements ValidationRule
{
    public function __construct(private readonly LocalDateTimeParser $parser)
    {
    }

    public function check(RawRow $row): ?RuleViolation
    {
        if ($row->get('ends_at') === '') {
            return null;
        }

        $starts = $this->parser->parse($row->get('starts_at'));
        $ends = $this->parser->parse($row->get('ends_at'));

        return $ends < $starts
            ? new RuleViolation(ReasonCode::EndsBeforeStart, 'ends_at is before starts_at.')
            : null;
    }
}
