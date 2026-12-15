<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Application\ApplyImport;
use EnrolmentSync\Application\Dto\ImportResult;
use EnrolmentSync\Application\ImportPipeline;
use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Application\PreviewImport;
use EnrolmentSync\Domain\Normalisation\LocalDateTimeParser;
use EnrolmentSync\Domain\Normalisation\RowNormaliser;
use EnrolmentSync\Domain\Validation\RecordFactory;
use EnrolmentSync\Domain\Validation\RuleChain;
use EnrolmentSync\Infrastructure\Csv\StreamingCsvSource;
use EnrolmentSync\Tests\Support\CollectingSink;
use EnrolmentSync\Tests\Support\RecordingLog;
use PHPUnit\Framework\TestCase;

/**
 * Behaviour that every ImportDatabase adapter must have. Subclasses give the adapter.
 * The same scenarios pass for PostgreSQL and in-memory: Liskov substitution evidence.
 */
abstract class ImportDatabaseContract extends TestCase
{
    protected const HEADER = 'email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at';

    protected ImportDatabase $database;
    protected RecordingLog $log;
    /** @var list<string> */
    private array $files = [];

    abstract protected function createDatabase(): ImportDatabase;

    /** @return array<string, string> "email|course" => "role/status/first last" */
    abstract protected function storedEnrolments(): array;

    protected function setUp(): void
    {
        $this->log = new RecordingLog();
        $this->database = $this->createDatabase();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    protected function pipeline(): ImportPipeline
    {
        $parser = new LocalDateTimeParser();

        return new ImportPipeline(new RowNormaliser(), new RecordFactory(RuleChain::standard($parser), $parser), $this->log);
    }

    /** @param list<string> $rows */
    protected function csv(array $rows): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($file, self::HEADER . "\n" . implode("\n", $rows) . "\n");
        $this->files[] = $file;

        return $file;
    }

    protected static function row(string $email, string $course, string $role = 'student', string $updated = '2026-02-01T08:00:00', string $status = 'active', string $first = 'Ann', string $last = 'Lee'): string
    {
        return implode(',', [$email, $first, $last, $course, $role, '2026-03-01T09:00:00', '2026-11-01T17:00:00', $status, $updated]);
    }

    protected function preview(string $file, ?CollectingSink $sink = null): CollectingSink
    {
        $sink ??= new CollectingSink();
        (new PreviewImport($this->database, $this->pipeline()))->execute(new StreamingCsvSource($file, $this->log), $sink);

        return $sink;
    }

    protected function apply(string $file, ?CollectingSink $sink = null): ImportResult
    {
        return (new ApplyImport($this->database, $this->pipeline(), $this->log))
            ->execute(new StreamingCsvSource($file, $this->log), $sink ?? new CollectingSink());
    }

    public function testSampleFileOnEmptyDatabase(): void
    {
        $verdicts = $this->preview(dirname(__DIR__, 2) . '/sample/enrolments_sample.csv')->verdicts();

        self::assertCount(36, $verdicts);
        self::assertSame('skip/invalid_email', $verdicts[5]);
        self::assertSame('skip/missing_field', $verdicts[10]);
        self::assertSame('conflict/role_conflict_in_file', $verdicts[15]);
        self::assertSame('conflict/role_conflict_in_file', $verdicts[16]);
        $others = array_diff_key($verdicts, [5 => 1, 10 => 1, 15 => 1, 16 => 1]);
        self::assertSame(['create/ok'], array_values(array_unique($others)));
    }

    public function testDuplicateAndStaleRowsInTheFile(): void
    {
        $file = $this->csv([
            self::row('a@x.com', 'CS101', updated: '2026-02-10T08:00:00'),
            self::row('a@x.com', 'CS101', updated: '2026-02-10T08:00:00'),  // same key, same age
            self::row('A@X.COM', 'cs101', updated: '2026-02-01T08:00:00'),  // same key after normalising, older
            self::row('a@x.com', 'CS101', updated: '2026-02-20T08:00:00'),  // newer: still a duplicate, first row wins
        ]);

        self::assertSame(
            [1 => 'create/ok', 2 => 'skip/duplicate_in_file', 3 => 'skip/stale_source', 4 => 'skip/duplicate_in_file'],
            $this->preview($file)->verdicts(),
        );
    }

    public function testRoleConflictWinsOverDuplicate(): void
    {
        $file = $this->csv([
            self::row('a@x.com', 'CS101', 'student'),
            self::row('a@x.com', 'CS101', 'student'),
            self::row('a@x.com', 'CS101', 'teacher'),
            self::row('a@x.com', 'MATH200', 'teacher'),
        ]);

        self::assertSame([
            1 => 'conflict/role_conflict_in_file',
            2 => 'conflict/role_conflict_in_file',
            3 => 'conflict/role_conflict_in_file',
            4 => 'create/ok',
        ], $this->preview($file)->verdicts());
    }

    public function testInvalidRowTakesNoPartInFileChecks(): void
    {
        $file = $this->csv([
            self::row('a@x.com', 'CS101', 'student'),
            str_replace('2026-03-01T09:00:00', 'bad', self::row('a@x.com', 'CS101', 'teacher')),
        ]);

        self::assertSame([1 => 'create/ok', 2 => 'skip/bad_date'], $this->preview($file)->verdicts());
    }

    public function testDryRunWritesNothing(): void
    {
        $this->preview($this->csv([self::row('a@x.com', 'CS101')]));

        self::assertSame([], $this->storedEnrolments());
    }

    public function testApplyThenSameFileAgainChangesNothing(): void
    {
        $file = $this->csv([self::row('a@x.com', 'CS101'), self::row('b@x.com', 'CS101', 'teacher'), 'bad-email,A,B,C,student,2026-03-01,,active,2026-02-01']);
        $this->apply($file);
        $before = $this->storedEnrolments();

        $second = new CollectingSink();
        $this->apply($file, $second);

        self::assertSame([1 => 'unchanged/ok', 2 => 'unchanged/ok', 3 => 'skip/invalid_email'], $second->verdicts());
        self::assertSame($before, $this->storedEnrolments());
        self::assertSame(0, $second->summary?->removals);
    }

    public function testOlderDataNeverOverwritesStoredData(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101', status: 'active', updated: '2026-02-10T08:00:00')]));

        $sink = new CollectingSink();
        $this->apply($this->csv([self::row('a@x.com', 'CS101', status: 'suspended', updated: '2026-02-01T08:00:00')]), $sink);

        self::assertSame([1 => 'skip/stale_source'], $sink->verdicts());
        self::assertSame(['a@x.com|CS101' => 'student/active/Ann Lee'], $this->storedEnrolments());
    }

    public function testEqualTimestampWithDifferentDataIsAnUpdate(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101', status: 'active')]));

        $sink = new CollectingSink();
        $this->apply($this->csv([self::row('a@x.com', 'CS101', status: 'suspended')]), $sink);

        self::assertSame([1 => 'update/ok'], $sink->verdicts());
        self::assertSame(['a@x.com|CS101' => 'student/suspended/Ann Lee'], $this->storedEnrolments());
    }

    public function testNewerTimestampWithSameDataIsAnUpdate(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101', updated: '2026-02-01T08:00:00')]));

        $sink = new CollectingSink();
        $this->apply($this->csv([self::row('a@x.com', 'CS101', updated: '2026-02-05T08:00:00')]), $sink);

        // The stored timestamp must move forward, or a later, older file could overwrite this data.
        self::assertSame([1 => 'update/ok'], $sink->verdicts());
    }

    public function testNameChangeIsAnUpdate(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101', first: 'ANN')]));

        $sink = new CollectingSink();
        $this->apply($this->csv([self::row('a@x.com', 'CS101', first: 'Annie')]), $sink);

        self::assertSame([1 => 'update/ok'], $sink->verdicts());
        self::assertSame(['a@x.com|CS101' => 'student/active/Annie Lee'], $this->storedEnrolments());
    }

    public function testEnrolmentsAbsentFromTheFileAreRemovedOnApply(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101'), self::row('b@x.com', 'CS101'), self::row('c@x.com', 'CS101')]));

        $preview = $this->preview($this->csv([self::row('a@x.com', 'CS101'), str_replace('Lee', '', self::row('b@x.com', 'CS101'))]));
        self::assertSame(1, $preview->summary?->removals);
        self::assertSame('c@x.com', $preview->removals[0]->email);
        self::assertCount(3, $this->storedEnrolments(), 'the dry run must not delete');

        $this->apply($this->csv([self::row('a@x.com', 'CS101'), str_replace('Lee', '', self::row('b@x.com', 'CS101'))]));

        // b stays: its row is in the file, only invalid. c goes: it is not in the file.
        self::assertSame(['a@x.com|CS101', 'b@x.com|CS101'], array_keys($this->storedEnrolments()));
    }

    public function testFileWithNoValidRowRemovesNothing(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101')]));

        $sink = new CollectingSink();
        $this->apply($this->csv(['not-an-email,A,B,CS101,student,2026-03-01,,active,2026-02-01']), $sink);

        self::assertSame(0, $sink->summary?->removals);
        self::assertCount(1, $this->storedEnrolments());
    }

    public function testNewestRowSetsThePersonName(): void
    {
        $this->apply($this->csv([
            self::row('a@x.com', 'CS101', updated: '2026-02-01T08:00:00', first: 'Old'),
            self::row('a@x.com', 'MATH200', updated: '2026-02-09T08:00:00', first: 'New'),
            self::row('a@x.com', 'PHY210', updated: '2026-02-05T08:00:00', first: 'Middle'),
        ]));

        self::assertSame('student/active/New Lee', $this->storedEnrolments()['a@x.com|CS101']);
    }
}
