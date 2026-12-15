<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Security;

/**
 * Stops CSV/formula injection in rejects.csv. A cell that a spreadsheet would run as a formula
 * (starts with = + - @ tab or carriage return) gets a leading apostrophe, so it shows as text.
 */
final class CsvCellSanitiser
{
    public function sanitise(string $cell): string
    {
        return $cell !== '' && str_contains("=+-@\t\r", $cell[0]) ? "'" . $cell : $cell;
    }
}
