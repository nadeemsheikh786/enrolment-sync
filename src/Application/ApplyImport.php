<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Dto\ImportResult;
use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\ImportMode;
use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Application\Port\RowSource;
use Throwable;

/**
 * Apply: plan again inside the locked transaction (never trust an old preview), then write.
 * 1 transaction: any failure rolls back everything.
 */
final readonly class ApplyImport
{
    public function __construct(
        private ImportDatabase $database,
        private ImportPipeline $pipeline,
        private ImportLog $log,
    ) {
    }

    public function execute(RowSource $source, OutcomeSink $sink): ImportResult
    {
        $session = $this->database->begin(ImportMode::Apply);
        try {
            $result = $this->pipeline->plan($source, $session, $sink);
            $session->apply();
            $session->finish();
            $this->log->info('import.applied', $result->summary->toArray()['actions']);

            return $result;
        } catch (Throwable $e) {
            $session->abort();
            throw $e;
        }
    }
}
