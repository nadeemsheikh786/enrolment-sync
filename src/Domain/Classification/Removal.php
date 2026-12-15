<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Classification;

/** A stored enrolment that is not in the file. Apply deletes it (decision D14). */
final readonly class Removal
{
    public function __construct(
        public string $email,
        public string $courseCode,
        public string $role,
    ) {
    }
}
