<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Dto\ImportResult;
use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Application\Port\ImportMode;
use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Application\Port\RowSource;
use Throwable;

/** Dry run: classify every row, write nothing. Works on an empty database and with no schema. */
final readonly class PreviewImport
{
    public function __construct(
        private ImportDatabase $database,
        private ImportPipeline $pipeline,
    ) {
    }

    public function execute(RowSource $source, OutcomeSink $sink): ImportResult
    {
        $session = $this->database->begin(ImportMode::DryRun);
        try {
            $result = $this->pipeline->plan($source, $session, $sink);
            $session->finish(); // DryRun mode: always a rollback.

            return $result;
        } catch (Throwable $e) {
            $session->abort();
            throw $e;
        }
    }
}
