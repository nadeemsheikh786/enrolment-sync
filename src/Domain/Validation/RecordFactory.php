<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Validation;

use EnrolmentSync\Domain\Model\Email;
use EnrolmentSync\Domain\Model\EnrolmentRecord;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Model\Role;
use EnrolmentSync\Domain\Model\Status;
use EnrolmentSync\Domain\Normalisation\LocalDateTimeParser;

/**
 * Turns a normalised row into either a valid EnrolmentRecord or a RuleViolation.
 */
final readonly class RecordFactory
{
    public function __construct(
        private RuleChain $rules,
        private LocalDateTimeParser $parser,
    ) {
    }

    public function build(RawRow $row): EnrolmentRecord|RuleViolation
    {
        $violation = $this->rules->firstViolation($row);
        if ($violation !== null) {
            return $violation;
        }

        $endsAt = $row->get('ends_at');

        return new EnrolmentRecord(
            line: $row->line,
            email: Email::fromString($row->get('email')),
            firstName: $row->get('first_name'),
            lastName: $row->get('last_name'),
            courseCode: $row->get('course_code'),
            role: Role::from($row->get('role')),
            startsAt: $this->parser->parse($row->get('starts_at')),
            endsAt: $endsAt === '' ? null : $this->parser->parse($endsAt),
            status: Status::from($row->get('status')),
            sourceUpdatedAt: $this->parser->parse($row->get('source_updated_at')),
        );
    }
}
