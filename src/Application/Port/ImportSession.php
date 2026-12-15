<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\Removal;
use EnrolmentSync\Domain\Classification\RowOutcome;
use EnrolmentSync\Domain\Model\EnrolmentRecord;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Validation\RuleViolation;

/**
 * 1 import inside 1 database transaction (unit of work).
 * Order of calls: stage*, classify, outcomes, [apply], [saveRun], finish. Call abort on any error.
 */
interface ImportSession
{
    /** A valid row. The normalised raw values are kept for the UI and the report. */
    public function stage(EnrolmentRecord $record, RawRow $row): void;

    /** A row that failed validation. It is kept for the report and for rejects.csv. */
    public function stageRejected(RawRow $row, RuleViolation $violation): void;

    /** Runs the in-file checks and the database checks for all staged rows. */
    public function classify(): void;

    /** @return iterable<RowOutcome> every row, ordered by line */
    public function outcomes(): iterable;

    /** Stored enrolments that are not in the file (decision D14). */
    public function removalCount(): int;

    /** @return list<Removal> */
    public function removals(int $limit): array;

    /** Writes creates and updates, deletes removals. Apply mode only. */
    public function apply(): void;

    /**
     * Saves the classified rows as an import run (Review and Apply modes).
     *
     * @param list<Removal> $removals a sample for the UI
     */
    public function saveRun(string $runId, string $fileSha256, ImportSummary $summary, array $removals, string $status): void;

    /** Moves a run from "previewed" to "applied". False if it is not "previewed" (already used). */
    public function claimRun(string $runId): bool;

    /** Commits (Review, Apply) or rolls back (DryRun). */
    public function finish(): void;

    /** Rolls back. Safe to call more than 1 time. */
    public function abort(): void;
}
