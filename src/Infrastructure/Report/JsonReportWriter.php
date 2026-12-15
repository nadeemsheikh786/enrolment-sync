<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Report;

use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\RowOutcome;

/**
 * Prints exactly {"rows":[{"line":1,"action":"create","reason":"ok"}]}, streamed row by row.
 * Nothing else: no summary, no removals (those are in the text format and the API).
 */
final class JsonReportWriter implements OutcomeSink
{
    private bool $started = false;

    /** @param resource $stream */
    public function __construct(private $stream)
    {
    }

    public function row(RowOutcome $outcome): void
    {
        fwrite($this->stream, ($this->started ? ',' : '{"rows":[') . json_encode(
            ['line' => $outcome->line, 'action' => $outcome->action->value, 'reason' => $outcome->reason->value],
            JSON_THROW_ON_ERROR,
        ));
        $this->started = true;
    }

    public function finish(ImportSummary $summary, array $removals): void
    {
        fwrite($this->stream, ($this->started ? '' : '{"rows":[') . "]}\n");
    }
}
