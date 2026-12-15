<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Validation;

use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Normalisation\LocalDateTimeParser;

/**
 * Runs rules in order and returns the first violation. The order is the brief's order.
 */
final readonly class RuleChain
{
    /** @param list<ValidationRule> $rules */
    public function __construct(private array $rules)
    {
    }

    public static function standard(LocalDateTimeParser $parser): self
    {
        return new self([
            new MissingFieldRule(),
            new EmailRule(),
            new DateRule($parser),
            new DateOrderRule($parser),
        ]);
    }

    public function firstViolation(RawRow $row): ?RuleViolation
    {
        foreach ($this->rules as $rule) {
            $violation = $rule->check($row);
            if ($violation !== null) {
                return $violation;
            }
        }

        return null;
    }
}
