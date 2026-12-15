<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\Removal;
use EnrolmentSync\Domain\Classification\RowOutcome;

final class CollectingSink implements OutcomeSink
{
    /** @var list<RowOutcome> */
    public array $rows = [];
    public ?ImportSummary $summary = null;
    /** @var list<Removal> */
    public array $removals = [];

    public function row(RowOutcome $outcome): void
    {
        $this->rows[] = $outcome;
    }

    public function finish(ImportSummary $summary, array $removals): void
    {
        $this->summary = $summary;
        $this->removals = $removals;
    }

    /** @return array<int, string> line => "action/reason" */
    public function verdicts(): array
    {
        $verdicts = [];
        foreach ($this->rows as $row) {
            $verdicts[$row->line] = $row->action->value . '/' . $row->reason->value;
        }

        return $verdicts;
    }
}
