<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Tests\Support\InMemoryImportDatabase;

final class InMemoryImportDatabaseTest extends ImportDatabaseContract
{
    private InMemoryImportDatabase $memory;

    protected function createDatabase(): ImportDatabase
    {
        return $this->memory = new InMemoryImportDatabase();
    }

    protected function storedEnrolments(): array
    {
        $stored = [];
        foreach ($this->memory->enrolments as $key => $e) {
            $person = $this->memory->people[$e['email']];
            $stored[$key] = sprintf('%s/%s/%s %s', $e['role'], $e['status'], $person['first_name'], $person['last_name']);
        }
        ksort($stored);

        return $stored;
    }
}
