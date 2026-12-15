<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\SchemaInstaller;

final readonly class CreateSchema
{
    public function __construct(
        private SchemaInstaller $installer,
        private ImportLog $log,
    ) {
    }

    public function execute(): void
    {
        $this->installer->install();
        $this->log->info('schema.ready');
    }
}
