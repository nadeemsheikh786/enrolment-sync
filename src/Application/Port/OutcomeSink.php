<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\Removal;
use EnrolmentSync\Domain\Classification\RowOutcome;

/** Receives the classified rows as a stream. A new output format is a new sink (open/closed). */
interface OutcomeSink
{
    public function row(RowOutcome $outcome): void;

    /** @param list<Removal> $removals a sample; the count is in the summary */
    public function finish(ImportSummary $summary, array $removals): void;
}
