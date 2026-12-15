<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\RowOutcome;

/** The API saves rows in the database (import_rows), so the HTTP response needs only the summary. */
final class SummarySink implements OutcomeSink
{
    public function row(RowOutcome $outcome): void
    {
    }

    public function finish(ImportSummary $summary, array $removals): void
    {
    }
}
