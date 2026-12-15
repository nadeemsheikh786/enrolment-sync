<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Dto\ImportResult;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\ImportSession;
use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Application\Port\RowSource;
use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Model\EnrolmentRecord;
use EnrolmentSync\Domain\Normalisation\RowNormaliser;
use EnrolmentSync\Domain\Validation\RecordFactory;

/**
 * The shared import core: Parse -> Normalise -> Validate -> Stage -> Classify -> Report.
 * Every use case (CLI, HTTP, MCP) goes through this class, so the rules exist in 1 place.
 */
final readonly class ImportPipeline
{
    public const REMOVAL_SAMPLE = 1000;

    public function __construct(
        private RowNormaliser $normaliser,
        private RecordFactory $records,
        private ImportLog $log,
    ) {
    }

    public function plan(RowSource $source, ImportSession $session, OutcomeSink $sink): ImportResult
    {
        $rows = 0;
        foreach ($source->rows() as $raw) {
            $rows++;
            $row = $this->normaliser->normalise($raw);
            $result = $this->records->build($row);
            if ($result instanceof EnrolmentRecord) {
                $session->stage($result, $row);
            } else {
                $session->stageRejected($row, $result);
            }
        }
        $session->classify();

        $summary = new ImportSummary();
        foreach ($session->outcomes() as $outcome) {
            $summary = $summary->with($outcome);
            $sink->row($outcome);
        }
        $summary = $summary->withRemovals($session->removalCount());
        $removals = $session->removals(self::REMOVAL_SAMPLE);
        $sink->finish($summary, $removals);

        $this->log->info('import.planned', [
            'rows' => $rows,
            'rejected' => $summary->rejected(),
            'removals' => $summary->removals,
            'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
        ]);

        return new ImportResult($summary, $removals);
    }
}
