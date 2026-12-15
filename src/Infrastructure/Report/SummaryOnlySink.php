<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Report;

use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\RowOutcome;

/** For the API and MCP: rows are saved in import_rows by the session, so the caller needs only the summary. */
final class SummaryOnlySink implements OutcomeSink
{
    public function row(RowOutcome $outcome): void
    {
    }

    public function finish(ImportSummary $summary, array $removals): void
    {
    }
}
