<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Application\Port\ImportMode;
use EnrolmentSync\Application\Port\ImportSession;

/**
 * In-memory adapter for the ImportDatabase port. The contract test suite runs the same
 * scenarios against this class and against PostgreSQL (Liskov substitution evidence).
 */
final class InMemoryImportDatabase implements ImportDatabase
{
    /** @var array<string, array{first_name: string, last_name: string, source_updated_at: string}> keyed by email */
    public array $people = [];

    /** @var array<string, array{email: string, course_code: string, role: string, starts_at: string, ends_at: ?string, status: string, source_updated_at: string}> keyed by "email|course" */
    public array $enrolments = [];

    /** @var array<string, array{sha: string, status: string, summary: array<string, mixed>}> */
    public array $runs = [];

    public function begin(ImportMode $mode): ImportSession
    {
        return new InMemoryImportSession($this, $mode);
    }
}
