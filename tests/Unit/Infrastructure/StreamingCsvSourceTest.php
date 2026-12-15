<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit\Infrastructure;

use EnrolmentSync\Application\InvalidImportFile;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Infrastructure\Csv\CsvLimits;
use EnrolmentSync\Infrastructure\Csv\StreamingCsvSource;
use EnrolmentSync\Tests\Support\RecordingLog;
use PHPUnit\Framework\TestCase;

final class StreamingCsvSourceTest extends TestCase
{
    private const HEADER = 'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at';
    private const ROW = 'a@example.com,Ann,Lee,CS101,student,2026-03-11T09:00:00,,active,2026-02-11T08:00:00';

    private string $file = '';
    private RecordingLog $log;

    protected function setUp(): void
    {
        $this->log = new RecordingLog();
    }

    protected function tearDown(): void
    {
        if ($this->file !== '' && is_file($this->file)) {
            unlink($this->file);
        }
    }

    /** @return list<RawRow> */
    private function read(string $content, CsvLimits $limits = new CsvLimits()): array
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($this->file, $content);

        return iterator_to_array((new StreamingCsvSource($this->file, $this->log, $limits))->rows(), false);
    }

    public function testReadsRowsWithLineNumbersExcludingHeader(): void
    {
        $rows = $this->read(self::HEADER . "\n" . self::ROW . "\n" . str_replace('a@', 'b@', self::ROW) . "\n");

        self::assertCount(2, $rows);
        self::assertSame(1, $rows[0]->line);
        self::assertSame(2, $rows[1]->line);
        self::assertSame('b@example.com', $rows[1]->get('email'));
    }

    public function testBomCrlfAndExtraColumnAreHandled(): void
    {
        $rows = $this->read("\xEF\xBB\xBF" . self::HEADER . ",notes\r\n" . self::ROW . ",hello\r\n");

        self::assertCount(1, $rows);
        self::assertSame('a@example.com', $rows[0]->get('email'));
        self::assertArrayNotHasKey('notes', $rows[0]->fields);
    }

    public function testCarriageReturnOnlyLineEnds(): void
    {
        self::assertCount(2, $this->read(self::HEADER . "\r" . self::ROW . "\r" . self::ROW));
    }

    public function testSemicolonTabAndPipeDelimiters(): void
    {
        foreach ([';', "\t", '|'] as $delimiter) {
            $rows = $this->read(str_replace(',', $delimiter, self::HEADER . "\n" . self::ROW . "\n"));
            self::assertSame('CS101', $rows[0]->get('course_code'), 'delimiter ' . json_encode($delimiter));
        }
    }

    public function testHeadersInAnyOrderAndCase(): void
    {
        $header = ' Source_Updated_At ,STATUS,ends_at,starts_at,role,course_code,last_name,first_name,Email';
        $row = '2026-02-11T08:00:00,active,,2026-03-11T09:00:00,student,CS101,Lee,Ann,a@example.com';

        $rows = $this->read($header . "\n" . $row . "\n");

        self::assertSame('a@example.com', $rows[0]->get('email'));
        self::assertSame('2026-02-11T08:00:00', $rows[0]->get('source_updated_at'));
    }

    public function testQuotedFieldsWithDelimitersQuotesAndNewLines(): void
    {
        $row = '"a@example.com","Ann, ""Annie""","Lee' . "\n" . 'Smith",CS101,student,2026-03-11T09:00:00,,active,2026-02-11T08:00:00';

        $rows = $this->read(self::HEADER . "\n" . $row . "\n" . self::ROW . "\n");

        self::assertCount(2, $rows);
        self::assertSame('Ann, "Annie"', $rows[0]->get('first_name'));
        self::assertSame("Lee\nSmith", $rows[0]->get('last_name'));
        self::assertSame(2, $rows[1]->line);
    }

    public function testBackslashIsAnOrdinaryCharacter(): void
    {
        $rows = $this->read(self::HEADER . "\n" . str_replace('Ann', 'Ann\\', self::ROW) . "\n");

        self::assertSame('Ann\\', $rows[0]->get('first_name'));
    }

    public function testEmptyLinesAreSkippedAndNotCounted(): void
    {
        $rows = $this->read("\n" . self::HEADER . "\n\n" . self::ROW . "\n\n,,,,,,,,\n" . self::ROW . "\n\n\n");

        self::assertCount(2, $rows);
        self::assertSame([1, 2], [$rows[0]->line, $rows[1]->line]);
    }

    public function testWindows1252RowIsConvertedAndLogged(): void
    {
        $rows = $this->read(self::HEADER . "\n" . str_replace('Ann', "Ren\xE9", self::ROW) . "\n" . self::ROW . "\n");

        self::assertSame('René', $rows[0]->get('first_name'));
        self::assertSame(['csv.encoding_converted'], $this->log->events());
    }

    public function testShortRowGivesEmptyValues(): void
    {
        $rows = $this->read(self::HEADER . "\na@example.com,Ann\n");

        self::assertSame('', $rows[0]->get('status'));
    }

    public function testMissingHeaderColumnIsAFileError(): void
    {
        $this->expectException(InvalidImportFile::class);
        $this->expectExceptionMessage('missing required columns: status');

        $this->read(str_replace(',status', '', self::HEADER) . "\n");
    }

    public function testDuplicateHeaderColumnIsAFileError(): void
    {
        $this->expectException(InvalidImportFile::class);

        $this->read(self::HEADER . ",email\n");
    }

    public function testEmptyFileIsAFileError(): void
    {
        $this->expectException(InvalidImportFile::class);

        $this->read("\n\n");
    }

    public function testUnclosedQuoteIsAFileErrorWithTheLine(): void
    {
        $this->expectException(InvalidImportFile::class);
        $this->expectExceptionMessage('starts at file line 3');

        $this->read(self::HEADER . "\n" . self::ROW . "\n\"a@example.com,Ann\n" . self::ROW . "\n");
    }

    public function testBinaryFileIsAFileError(): void
    {
        $this->expectException(InvalidImportFile::class);
        $this->expectExceptionMessage('binary');

        $this->read("\x89PNG\r\n\x1A\n\0\0\0\rIHDR");
    }

    public function testRecordOverTheByteLimitIsAFileError(): void
    {
        $this->expectException(InvalidImportFile::class);
        $this->expectExceptionMessage('longer than 100 bytes');

        $this->read(self::HEADER . "\n" . str_repeat('x', 200) . "\n", new CsvLimits(maxRecordBytes: 100));
    }

    public function testTooManyRowsIsAFileError(): void
    {
        $this->expectException(InvalidImportFile::class);

        $this->read(self::HEADER . "\n" . self::ROW . "\n" . self::ROW . "\n", new CsvLimits(maxRows: 1));
    }

    public function testMissingFileIsAFileError(): void
    {
        $this->expectException(InvalidImportFile::class);

        iterator_to_array((new StreamingCsvSource('/no/such/file.csv', $this->log))->rows());
    }

    public function testLargeFileStreamsWithLowMemory(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'csv');
        $handle = fopen($this->file, 'wb');
        self::assertNotFalse($handle);
        fwrite($handle, self::HEADER . "\n");
        for ($i = 0; $i < 50_000; $i++) {
            fwrite($handle, str_replace('a@', "u$i@", self::ROW) . "\n");
        }
        fclose($handle);

        $before = memory_get_usage();
        $count = 0;
        foreach ((new StreamingCsvSource($this->file, $this->log))->rows() as $row) {
            $count++;
        }

        self::assertSame(50_000, $count);
        self::assertLessThan(2 * 1024 * 1024, memory_get_peak_usage() - $before);
    }
}
