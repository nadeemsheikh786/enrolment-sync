<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Report;

use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Infrastructure\Security\CsvCellSanitiser;

/** Writes rejects.csv: the rows to fix, with the reason first, then the row values. */
final readonly class RejectsCsvWriter
{
    public function __construct(private CsvCellSanitiser $sanitiser = new CsvCellSanitiser())
    {
    }

    /**
     * @param resource                                                                       $stream
     * @param iterable<array{line: int, reason: string, detail: string, raw: array<string, string>}> $rows
     */
    public function write($stream, iterable $rows): void
    {
        fputcsv($stream, ['line', 'reason', 'problem', ...RawRow::COLUMNS], ',', '"', '');
        foreach ($rows as $row) {
            $problem = $row['detail'] !== '' ? $row['detail'] : (ReasonCode::tryFrom($row['reason'])?->describe() ?? '');
            $cells = [(string) $row['line'], $row['reason'], $problem];
            foreach (RawRow::COLUMNS as $column) {
                $cells[] = $row['raw'][$column] ?? '';
            }
            fputcsv($stream, array_map($this->sanitiser->sanitise(...), $cells), ',', '"', '');
        }
    }
}
