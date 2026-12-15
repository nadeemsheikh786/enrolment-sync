<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Classification;

/** The fixed list of reason codes from the brief. Do not add cases without a decision. */
enum ReasonCode: string
{
    case Ok = 'ok';
    case InvalidEmail = 'invalid_email';
    case MissingField = 'missing_field';
    case BadDate = 'bad_date';
    case EndsBeforeStart = 'ends_before_start';
    case RoleConflictInFile = 'role_conflict_in_file';
    case StaleSource = 'stale_source';
    case DuplicateInFile = 'duplicate_in_file';

    /** Plain-language text for people (UI, text report, rejects.csv). */
    public function describe(): string
    {
        return match ($this) {
            self::Ok => 'Valid row.',
            self::InvalidEmail => 'The email address is not valid.',
            self::MissingField => 'A required field is empty or has no usable value.',
            self::BadDate => 'A date is not a valid local date and time.',
            self::EndsBeforeStart => 'The end date is before the start date.',
            self::RoleConflictInFile => 'The file gives this person more than 1 role in this course.',
            self::StaleSource => 'The data is older than data already known.',
            self::DuplicateInFile => 'An earlier row in the file has the same email, course and role.',
        };
    }
}
