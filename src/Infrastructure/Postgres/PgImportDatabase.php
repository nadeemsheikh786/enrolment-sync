<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Postgres;

use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\ImportMode;
use EnrolmentSync\Application\Port\ImportSession;

final readonly class PgImportDatabase implements ImportDatabase
{
    public function __construct(
        private PdoConnectionFactory $connections,
        private ImportLog $log,
    ) {
    }

    public function begin(ImportMode $mode): ImportSession
    {
        return PgImportSession::begin($this->connections->connect(), $mode, $this->log);
    }
}
