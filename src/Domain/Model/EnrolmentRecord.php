<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Model;

use DateTimeImmutable;

/**
 * 1 valid, normalised enrolment row. All instants are in UTC.
 */
final readonly class EnrolmentRecord
{
    public function __construct(
        public int $line,
        public Email $email,
        public string $firstName,
        public string $lastName,
        public string $courseCode,
        public Role $role,
        public DateTimeImmutable $startsAt,
        public ?DateTimeImmutable $endsAt,
        public Status $status,
        public DateTimeImmutable $sourceUpdatedAt,
    ) {
    }
}
