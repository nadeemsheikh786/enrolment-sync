<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\ImportRunStore;
use EnrolmentSync\Application\Port\UploadStore;

/** Privacy: deletes saved runs and uploaded files older than the retention period. */
final readonly class PurgeImports
{
    public function __construct(
        private ImportRunStore $runs,
        private UploadStore $uploads,
        private ImportLog $log,
        private int $retentionHours,
    ) {
    }

    public function execute(): int
    {
        $runIds = $this->runs->purgeOlderThan($this->retentionHours);
        $files = $this->uploads->purgeOlderThan($this->retentionHours);
        $this->log->info('purge.done', ['runs' => count($runIds), 'files' => $files]);

        return count($runIds);
    }
}
