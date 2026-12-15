<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Validation;

use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Normalisation\InvalidLocalDateTime;
use EnrolmentSync\Domain\Normalisation\LocalDateTimeParser;

final class DateRule implements ValidationRule
{
    private const DATE_COLUMNS = ['starts_at', 'ends_at', 'source_updated_at'];

    public function __construct(private readonly LocalDateTimeParser $parser)
    {
    }

    public function check(RawRow $row): ?RuleViolation
    {
        foreach (self::DATE_COLUMNS as $column) {
            $value = $row->get($column);
            if ($value === '') {
                continue; // Emptiness is MissingFieldRule's job.
            }
            try {
                $this->parser->parse($value);
            } catch (InvalidLocalDateTime $e) {
                return new RuleViolation(ReasonCode::BadDate, sprintf('%s: %s', $column, $e->getMessage()));
            }
        }

        return null;
    }
}
