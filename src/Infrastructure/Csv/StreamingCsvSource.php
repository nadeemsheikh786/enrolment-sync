<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Csv;

use EnrolmentSync\Application\InvalidImportFile;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\RowSource;
use EnrolmentSync\Domain\Model\RawRow;
use Generator;

/**
 * Streams a CSV file record by record. Memory use does not grow with file size.
 *
 * - Removes a UTF-8 BOM. Detects the delimiter (, ; tab |) from the header.
 * - Accepts \n, \r\n and \r line ends. Quoted fields can contain delimiters, quotes ("") and new lines.
 * - Headers: any order, any case, outer spaces ignored. Extra columns ignored.
 * - Encoding: each record that is not valid UTF-8 is decoded as Windows-1252 (decision D2).
 * - Empty lines (and rows with only empty fields) are skipped and not counted (decision D3).
 * - File-level errors: unreadable file, binary content, missing header columns,
 *   unclosed quote, record over the byte limit, too many rows.
 */
final class StreamingCsvSource implements RowSource
{
    private const CHUNK_BYTES = 65_536;
    private const DELIMITERS = [',', ';', "\t", '|'];

    /** @var resource|null */
    private $handle;
    private string $buffer = '';
    private bool $eof = false;
    private int $physicalLine = 1;
    /** Bytes of the buffer that are already consumed. */
    private int $offset = 0;

    public function __construct(
        private readonly string $path,
        private readonly ImportLog $log,
        private readonly CsvLimits $limits = new CsvLimits(),
    ) {
    }

    /** @return Generator<RawRow> */
    public function rows(): Generator
    {
        $this->open();
        try {
            $records = $this->records();
            $header = $this->nextNonEmpty($records);
            if ($header === null) {
                throw new InvalidImportFile('The file is empty: no header row.');
            }
            $delimiter = $this->detectDelimiter($header);
            $columns = $this->mapHeader($this->split($header, $delimiter));

            $line = 0;
            for (; $records->valid(); $records->next()) {
                $fields = $this->split($records->current(), $delimiter);
                if ($this->isEmpty($fields)) {
                    continue;
                }
                $line++;
                if ($line > $this->limits->maxRows) {
                    throw new InvalidImportFile(sprintf('The file has more than %d data rows.', $this->limits->maxRows));
                }
                $values = [];
                foreach ($columns as $name => $index) {
                    $values[$name] = $fields[$index] ?? '';
                }
                yield new RawRow($line, $values);
            }
        } finally {
            $this->close();
        }
    }

    private function open(): void
    {
        if (!is_file($this->path) || !is_readable($this->path)) {
            throw new InvalidImportFile('The file does not exist or cannot be read.');
        }
        $handle = @fopen($this->path, 'rb');
        if ($handle === false) {
            throw new InvalidImportFile('The file cannot be opened.');
        }
        $this->handle = $handle;
        $this->buffer = '';
        $this->offset = 0;
        $this->eof = false;
        $this->physicalLine = 1;

        $this->fill();
        if (str_starts_with($this->buffer, "\xEF\xBB\xBF")) {
            $this->buffer = substr($this->buffer, 3);
        }
        if (str_contains(substr($this->buffer, 0, 8192), "\0")) {
            throw new InvalidImportFile('The file is binary, not CSV text.');
        }
    }

    private function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
        $this->handle = null;
    }

    /** Reads more bytes into the buffer. Returns false at end of file. */
    private function fill(): bool
    {
        if ($this->eof || !is_resource($this->handle)) {
            return false;
        }
        $chunk = fread($this->handle, self::CHUNK_BYTES);
        if ($chunk === false || $chunk === '') {
            $this->eof = true;

            return false;
        }
        $this->buffer .= $chunk;

        return true;
    }

    /**
     * Splits the byte stream into records. A record ends at a line break outside quotes.
     * Bytes for quote and line break are the same in UTF-8 and Windows-1252, so splitting before decoding is safe.
     *
     * @return Generator<int, string>
     */
    private function records(): Generator
    {
        while (true) {
            if ($this->offset > self::CHUNK_BYTES) {
                // Drop consumed bytes about once per chunk, not once per record (a copy per record is too slow).
                $this->buffer = substr($this->buffer, $this->offset);
                $this->offset = 0;
            }
            $start = $this->offset;
            $pos = $start;
            $inQuotes = false;
            $startLine = $this->physicalLine;
            while (true) {
                $pos += strcspn($this->buffer, $inQuotes ? '"' : "\"\r\n", $pos);
                if ($pos - $start > $this->limits->maxRecordBytes) {
                    throw new InvalidImportFile(sprintf(
                        'A record that starts at file line %d is longer than %d bytes.',
                        $startLine,
                        $this->limits->maxRecordBytes,
                    ));
                }
                if ($pos >= strlen($this->buffer)) {
                    if ($this->fill()) {
                        continue;
                    }
                    if ($inQuotes) {
                        throw new InvalidImportFile(sprintf(
                            'Malformed CSV: a quoted field that starts at file line %d is not closed.',
                            $startLine,
                        ));
                    }
                    if ($pos > $start) {
                        yield $this->decode(substr($this->buffer, $start, $pos - $start), $startLine);
                    }

                    return;
                }
                $char = $this->buffer[$pos];
                if ($char === '"') {
                    if ($inQuotes && $pos + 1 >= strlen($this->buffer)) {
                        $this->fill();
                    }
                    if ($inQuotes && ($this->buffer[$pos + 1] ?? '') === '"') {
                        $pos += 2;
                        continue;
                    }
                    $inQuotes = !$inQuotes;
                    $pos++;
                    continue;
                }
                if ($inQuotes) {
                    // A line break inside a quoted field: count it, keep it in the record.
                    $pos++;
                    continue;
                }
                break; // A line break outside quotes ends the record.
            }

            $record = substr($this->buffer, $start, $pos - $start);
            $breakLength = 1;
            if ($this->buffer[$pos] === "\r") {
                if ($pos + 1 >= strlen($this->buffer)) {
                    $this->fill();
                }
                if (($this->buffer[$pos + 1] ?? '') === "\n") {
                    $breakLength = 2;
                }
            }
            $this->physicalLine += 1 + substr_count($record, "\n") + substr_count(str_replace("\r\n", "\n", $record), "\r");
            $this->offset = $pos + $breakLength;

            yield $this->decode($record, $startLine);
        }
    }

    private function decode(string $record, int $fileLine): string
    {
        if (mb_check_encoding($record, 'UTF-8')) {
            return $record;
        }
        $this->log->warning('csv.encoding_converted', ['file_line' => $fileLine, 'from' => 'Windows-1252']);

        return mb_convert_encoding($record, 'UTF-8', 'Windows-1252');
    }

    /**
     * Returns the first non-empty record and moves the generator past it.
     * We step the generator by hand: PHP cannot rewind a generator, so a second foreach would fail.
     *
     * @param Generator<int, string> $records
     */
    private function nextNonEmpty(Generator $records): ?string
    {
        for (; $records->valid(); $records->next()) {
            $record = $records->current();
            if (trim($record) !== '') {
                $records->next();

                return $record;
            }
        }

        return null;
    }

    private function detectDelimiter(string $header): string
    {
        $best = ',';
        $bestCount = 0;
        foreach (self::DELIMITERS as $delimiter) {
            $count = substr_count($header, $delimiter);
            if ($count > $bestCount) {
                [$best, $bestCount] = [$delimiter, $count];
            }
        }

        return $best;
    }

    /** @return list<string> */
    private function split(string $record, string $delimiter): array
    {
        // Empty escape character: only RFC 4180 doubled quotes are special, backslash is a normal character.
        return array_map(
            static fn (?string $field): string => (string) $field,
            str_getcsv($record, $delimiter, '"', ''),
        );
    }

    /**
     * @param list<string> $header
     *
     * @return array<string, int> column name => field index
     */
    private function mapHeader(array $header): array
    {
        $positions = [];
        foreach ($header as $index => $name) {
            $key = mb_strtolower(trim($name), 'UTF-8');
            if (in_array($key, RawRow::COLUMNS, true)) {
                if (isset($positions[$key])) {
                    throw new InvalidImportFile(sprintf('The header has the column "%s" more than 1 time.', $key));
                }
                $positions[$key] = $index;
            }
        }
        $missing = array_values(array_diff(RawRow::COLUMNS, array_keys($positions)));
        if ($missing !== []) {
            throw new InvalidImportFile('The header is missing required columns: ' . implode(', ', $missing) . '.');
        }

        return $positions;
    }

    /** @param list<string> $fields */
    private function isEmpty(array $fields): bool
    {
        foreach ($fields as $field) {
            if (trim($field) !== '') {
                return false;
            }
        }

        return true;
    }
}
