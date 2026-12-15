<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Infrastructure\Postgres\PgImportDatabase;
use EnrolmentSync\Tests\Support\CollectingSink;
use EnrolmentSync\Tests\Support\TestDatabase;
use PDO;

final class PgImportDatabaseTest extends ImportDatabaseContract
{
    private PDO $migrator;

    protected function createDatabase(): ImportDatabase
    {
        $this->migrator = TestDatabase::resetSchema($this);

        return new PgImportDatabase(TestDatabase::appConnections(), $this->log);
    }

    protected function storedEnrolments(): array
    {
        $statement = $this->migrator->query(
            "SELECT p.email || '|' || e.course_code AS k, e.role || '/' || e.status || '/' || p.first_name || ' ' || p.last_name AS v
             FROM enrolments e JOIN people p ON p.id = e.person_id ORDER BY 1",
        );
        self::assertNotFalse($statement);

        /** @var array<string, string> */
        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function checksum(): string
    {
        $statement = $this->migrator->query(
            "SELECT md5(coalesce(string_agg(t::text, ',' ORDER BY t::text), '')) FROM (
                SELECT p.*::text AS t FROM people p UNION ALL SELECT e.*::text FROM enrolments e) x",
        );
        self::assertNotFalse($statement);

        return (string) $statement->fetchColumn();
    }

    public function testDryRunChecksumIsTheSameBeforeAndAfter(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101'), self::row('b@x.com', 'CS101')]));
        $before = $this->checksum();

        $this->preview($this->csv([self::row('a@x.com', 'CS101', status: 'suspended'), self::row('c@x.com', 'CS101')]));

        self::assertSame($before, $this->checksum());
    }

    public function testDryRunWorksWithNoSchemaAndCreatesNoTable(): void
    {
        TestDatabase::dropSchema($this->migrator);

        $verdicts = $this->preview(dirname(__DIR__, 2) . '/sample/enrolments_sample.csv')->verdicts();

        self::assertSame('create/ok', $verdicts[1]);
        self::assertSame('conflict/role_conflict_in_file', $verdicts[16]);
        $tables = $this->migrator->query("SELECT count(*) FROM pg_tables WHERE schemaname = 'public'");
        self::assertNotFalse($tables);
        self::assertSame(0, (int) $tables->fetchColumn());
    }

    public function testStoredTimesAreUtc(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101')]));

        $statement = $this->migrator->query("SELECT to_char(starts_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS') FROM enrolments");
        self::assertNotFalse($statement);
        // 2026-03-01 09:00 in Auckland (NZDT, UTC+13) is 2026-02-28 20:00 UTC.
        self::assertSame('2026-02-28T20:00:00', $statement->fetchColumn());
    }

    public function testValuesThatLookLikeSqlAreStoredAsText(): void
    {
        $name = "Robert'); DROP TABLE people;--";
        $this->apply($this->csv(['a@x.com,"' . $name . '",Lee,CS101,student,2026-03-01,,active,2026-02-01']));

        $statement = $this->migrator->query('SELECT first_name FROM people');
        self::assertNotFalse($statement);
        self::assertSame($name, $statement->fetchColumn());
    }

    public function testHundredsOfRowsAcrossCopyBatches(): void
    {
        $rows = [];
        for ($i = 1; $i <= 12_000; $i++) {
            $rows[] = self::row("u$i@x.com", 'CS' . ($i % 7));
        }
        $sink = new CollectingSink();
        $this->apply($this->csv($rows), $sink);

        self::assertSame(12_000, $sink->summary?->count(\EnrolmentSync\Domain\Classification\Action::Create));
        self::assertCount(12_000, $this->storedEnrolments());
        self::assertSame(range(1, 12_000), array_keys($sink->verdicts()));
    }

    public function testUpdateDetailNamesTheChangedFields(): void
    {
        $this->apply($this->csv([self::row('a@x.com', 'CS101', status: 'active')]));

        $sink = $this->preview($this->csv([self::row('a@x.com', 'CS101', status: 'suspended', updated: '2026-02-05T08:00:00')]));

        self::assertSame('update', $sink->rows[0]->action->value);
        self::assertStringContainsString('status: active -> suspended', $sink->rows[0]->detail);
        self::assertStringContainsString('source_updated_at: ', $sink->rows[0]->detail);
        self::assertStringNotContainsString('role:', $sink->rows[0]->detail);
    }
}
