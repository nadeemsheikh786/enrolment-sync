<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Report;

use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Domain\Classification\Action;
use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Classification\RowOutcome;

/** Human report: counts, removals, and the rows that need attention. */
final class TextReportWriter implements OutcomeSink
{
    private const MAX_LISTED = 1000;

    /** @var list<RowOutcome> */
    private array $attention = [];
    private int $notListed = 0;

    /** @param resource $stream */
    public function __construct(private $stream, private readonly bool $dryRun)
    {
    }

    public function row(RowOutcome $outcome): void
    {
        // Rejected rows say why; updates say what changes. Creates and unchanged rows need no attention.
        if ($outcome->reason === ReasonCode::Ok && $outcome->action !== Action::Update) {
            return;
        }
        if (count($this->attention) < self::MAX_LISTED) {
            $this->attention[] = $outcome;
        } else {
            $this->notListed++;
        }
    }

    public function finish(ImportSummary $summary, array $removals): void
    {
        $out = [];
        $out[] = $this->dryRun ? 'DRY RUN: nothing was written.' : 'APPLIED: the database now matches the file.';
        $out[] = '';
        $out[] = sprintf('Rows: %d', $summary->total());
        foreach (Action::cases() as $action) {
            $out[] = sprintf('  %-10s %d', $action->value, $summary->count($action));
        }
        $out[] = sprintf('  %-10s %d  (stored enrolments not in the file%s)', 'removals', $summary->removals, $this->dryRun ? '; apply deletes them' : '');

        if ($removals !== []) {
            $out[] = '';
            $out[] = 'Removals:';
            foreach ($removals as $removal) {
                $out[] = sprintf('  %s  %s  %s', $removal->email, $removal->courseCode, $removal->role);
            }
            if ($summary->removals > count($removals)) {
                $out[] = sprintf('  ... and %d more', $summary->removals - count($removals));
            }
        }

        if ($this->attention !== []) {
            $out[] = '';
            $out[] = 'Rows that change or need attention:';
            $out[] = sprintf('  %6s  %-9s  %-22s  %s', 'line', 'action', 'reason', 'detail');
            foreach ($this->attention as $row) {
                $out[] = sprintf(
                    '  %6d  %-9s  %-22s  %s',
                    $row->line,
                    $row->action->value,
                    $row->reason->value,
                    $row->detail !== '' || $row->reason === ReasonCode::Ok ? $row->detail : $row->reason->describe(),
                );
            }
            if ($this->notListed > 0) {
                $out[] = sprintf('  ... and %d more', $this->notListed);
            }
        }

        fwrite($this->stream, implode("\n", $out) . "\n");
    }
}
