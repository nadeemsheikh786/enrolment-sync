<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Postgres;

use EnrolmentSync\Application\Port\DatabaseUnavailable;
use EnrolmentSync\Application\Port\ImportBusy;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\ImportMode;
use EnrolmentSync\Application\Port\ImportSession;
use EnrolmentSync\Domain\Classification\Action;
use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Classification\Removal;
use EnrolmentSync\Domain\Classification\RowOutcome;
use EnrolmentSync\Domain\Model\EnrolmentRecord;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Validation\RuleViolation;
use Generator;
use LogicException;
use PDO;
use PDOException;

/**
 * 1 import in 1 PostgreSQL transaction.
 *
 * Memory: rows go to a TEMP table with COPY in batches; classification runs in SQL;
 * results come back through a server-side cursor. PHP never holds the whole file.
 * Safety: every value is a bound parameter or COPY data. SQL text is constant.
 */
final class PgImportSession implements ImportSession
{
    private const BATCH = 5000;
    /** Constant key for pg_advisory_xact_lock: only 1 import writes at a time. */
    private const LOCK_KEY = 732_451_001;
    private const TS = 'Y-m-d H:i:s.uP';

    private const STAGE_TABLE = <<<'SQL'
        CREATE TEMP TABLE stage (
            line INTEGER PRIMARY KEY,
            email TEXT NOT NULL,
            first_name TEXT NOT NULL,
            last_name TEXT NOT NULL,
            course_code TEXT NOT NULL,
            role TEXT NOT NULL,
            starts_at TIMESTAMPTZ NULL,
            ends_at TIMESTAMPTZ NULL,
            status TEXT NOT NULL,
            source_updated_at TIMESTAMPTZ NULL,
            reject_reason TEXT NULL,
            reject_detail TEXT NOT NULL,
            raw JSONB NOT NULL
        ) ON COMMIT DROP
        SQL;

    private const STAGE_COLUMNS = 'line,email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at,reject_reason,reject_detail,raw';

    private const STORED_FROM_SCHEMA = <<<'SQL'
        SELECT p.email, p.first_name, p.last_name, e.course_code, e.role,
               e.starts_at, e.ends_at, e.status, e.source_updated_at
        FROM enrolments e JOIN people p ON p.id = e.person_id
        SQL;

    /** Used when the schema does not exist yet (dry run on a new database): nothing is stored. */
    private const STORED_EMPTY = <<<'SQL'
        SELECT NULL::text AS email, NULL::text AS first_name, NULL::text AS last_name, NULL::text AS course_code,
               NULL::text AS role, NULL::timestamptz AS starts_at, NULL::timestamptz AS ends_at,
               NULL::text AS status, NULL::timestamptz AS source_updated_at
        WHERE false
        SQL;

    /**
     * The classification. Order of checks (decisions D12, D13):
     * 1. role_conflict_in_file: every row of an (email, course) group with more than 1 role.
     * 2. later rows of the same (email, course, role): stale_source if older than the first row, else duplicate_in_file.
     * 3. database: create / skip stale_source / unchanged / update. Equal timestamp + different data = update.
     * Rows that failed validation keep their reason.
     */
    private const PLAN_SQL = <<<'SQL'
        CREATE TEMP TABLE plan ON COMMIT DROP AS
        WITH stored AS (%s),
        valid AS (SELECT * FROM stage WHERE reject_reason IS NULL),
        conflict_keys AS (
            SELECT email, course_code FROM valid
            GROUP BY email, course_code HAVING count(DISTINCT role) > 1
        ),
        ranked AS (
            SELECT v.*,
                   (k.email IS NOT NULL) AS in_conflict,
                   row_number() OVER w AS rn,
                   first_value(v.source_updated_at) OVER w AS first_ts
            FROM valid v
            LEFT JOIN conflict_keys k ON k.email = v.email AND k.course_code = v.course_code
            WINDOW w AS (PARTITION BY v.email, v.course_code, v.role ORDER BY v.line)
        ),
        decided AS (
            SELECT r.line,
                CASE
                    WHEN r.in_conflict THEN 'conflict/role_conflict_in_file'
                    WHEN r.rn > 1 AND r.source_updated_at < r.first_ts THEN 'skip/stale_source/file'
                    WHEN r.rn > 1 THEN 'skip/duplicate_in_file'
                    WHEN s.email IS NULL THEN 'create/ok'
                    WHEN s.source_updated_at > r.source_updated_at THEN 'skip/stale_source/stored'
                    WHEN (s.role, s.starts_at, s.ends_at, s.status, s.source_updated_at, s.first_name, s.last_name)
                         IS NOT DISTINCT FROM
                         (r.role, r.starts_at, r.ends_at, r.status, r.source_updated_at, r.first_name, r.last_name)
                        THEN 'unchanged/ok'
                    ELSE 'update/ok'
                END AS verdict,
                -- For an update: which fields change, old -> new, so the preview shows what will change.
                CASE WHEN s.email IS NOT NULL THEN concat_ws('; ',
                    CASE WHEN s.first_name IS DISTINCT FROM r.first_name THEN 'first_name: ' || s.first_name || ' -> ' || r.first_name END,
                    CASE WHEN s.last_name IS DISTINCT FROM r.last_name THEN 'last_name: ' || s.last_name || ' -> ' || r.last_name END,
                    CASE WHEN s.role IS DISTINCT FROM r.role THEN 'role: ' || s.role || ' -> ' || r.role END,
                    CASE WHEN s.status IS DISTINCT FROM r.status THEN 'status: ' || s.status || ' -> ' || r.status END,
                    CASE WHEN s.starts_at IS DISTINCT FROM r.starts_at THEN 'starts_at: ' || s.starts_at::text || ' -> ' || r.starts_at::text END,
                    CASE WHEN s.ends_at IS DISTINCT FROM r.ends_at THEN 'ends_at: ' || coalesce(s.ends_at::text, 'none') || ' -> ' || coalesce(r.ends_at::text, 'none') END,
                    CASE WHEN s.source_updated_at IS DISTINCT FROM r.source_updated_at THEN 'source_updated_at: ' || s.source_updated_at::text || ' -> ' || r.source_updated_at::text END
                ) ELSE '' END AS changes
            FROM ranked r
            LEFT JOIN stored s ON s.email = r.email AND s.course_code = r.course_code
        )
        SELECT line,
               split_part(verdict, '/', 1) AS action,
               split_part(verdict, '/', 2) AS reason,
               CASE split_part(verdict, '/', 3)
                   WHEN 'file' THEN 'Older than an earlier row in the file.'
                   WHEN 'stored' THEN 'Older than the stored enrolment.'
                   ELSE changes
               END AS detail
        FROM decided
        UNION ALL
        SELECT line, 'skip', reject_reason, reject_detail FROM stage WHERE reject_reason IS NOT NULL
        SQL;

    /** Stored enrolments whose (email, course) is not in the file. Never when the file has no valid row (D14). */
    private const REMOVALS_WHERE = <<<'SQL'
        FROM enrolments e JOIN people p ON p.id = e.person_id
        WHERE EXISTS (SELECT 1 FROM stage WHERE reject_reason IS NULL)
          AND NOT EXISTS (SELECT 1 FROM stage s WHERE s.email = p.email AND s.course_code = e.course_code)
        SQL;

    /** People: the newest written row for each email wins. Guard: never overwrite with older data. */
    private const UPSERT_PEOPLE = <<<'SQL'
        INSERT INTO people (email, first_name, last_name, source_updated_at)
        SELECT DISTINCT ON (s.email) s.email, s.first_name, s.last_name, s.source_updated_at
        FROM stage s JOIN plan p ON p.line = s.line AND p.action IN ('create', 'update')
        ORDER BY s.email, s.source_updated_at DESC, s.line DESC
        ON CONFLICT (email) DO UPDATE
           SET first_name = EXCLUDED.first_name,
               last_name = EXCLUDED.last_name,
               source_updated_at = EXCLUDED.source_updated_at,
               updated_at = now()
         WHERE EXCLUDED.source_updated_at >= people.source_updated_at
        SQL;

    private const UPSERT_ENROLMENTS = <<<'SQL'
        INSERT INTO enrolments (person_id, course_code, role, starts_at, ends_at, status, source_updated_at)
        SELECT pe.id, s.course_code, s.role, s.starts_at, s.ends_at, s.status, s.source_updated_at
        FROM stage s
        JOIN plan p ON p.line = s.line AND p.action IN ('create', 'update')
        JOIN people pe ON pe.email = s.email
        ON CONFLICT (person_id, course_code) DO UPDATE
           SET role = EXCLUDED.role,
               starts_at = EXCLUDED.starts_at,
               ends_at = EXCLUDED.ends_at,
               status = EXCLUDED.status,
               source_updated_at = EXCLUDED.source_updated_at,
               updated_at = now()
         WHERE EXCLUDED.source_updated_at >= enrolments.source_updated_at
        SQL;

    /** @var list<string> COPY lines waiting for the next batch */
    private array $batch = [];
    private bool $open = true;
    private bool $classified = false;

    private function __construct(
        private readonly PDO $pdo,
        private readonly ImportMode $mode,
        private readonly ImportLog $log,
        private readonly bool $schemaExists,
    ) {
    }

    public static function begin(PDO $pdo, ImportMode $mode, ImportLog $log): self
    {
        try {
            $pdo->beginTransaction();
            if ($mode === ImportMode::Apply) {
                $pdo->prepare('SELECT pg_advisory_xact_lock(:key)')->execute(['key' => self::LOCK_KEY]);
            }
            $check = $pdo->query("SELECT to_regclass('public.enrolments') IS NOT NULL AND to_regclass('public.people') IS NOT NULL");
            $schemaExists = $check !== false && (bool) $check->fetchColumn();
            if (!$schemaExists && $mode !== ImportMode::DryRun) {
                $pdo->rollBack();

                throw new DatabaseUnavailable('The database schema does not exist. Run: php bin/sync create-schema');
            }
            $pdo->exec(self::STAGE_TABLE);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw self::translate($e, $log);
        }

        return new self($pdo, $mode, $log, $schemaExists);
    }

    public function stage(EnrolmentRecord $record, RawRow $row): void
    {
        $this->batch[] = self::copyLine([
            (string) $record->line,
            $record->email->value,
            $record->firstName,
            $record->lastName,
            $record->courseCode,
            $record->role->value,
            $record->startsAt->format(self::TS),
            $record->endsAt?->format(self::TS),
            $record->status->value,
            $record->sourceUpdatedAt->format(self::TS),
            null,
            '',
            json_encode($row->fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
        $this->flushIfFull();
    }

    public function stageRejected(RawRow $row, RuleViolation $violation): void
    {
        // Dates stay NULL: they may be invalid. Email and course are kept so removals ignore this row's key.
        $this->batch[] = self::copyLine([
            (string) $row->line,
            $row->get('email'),
            $row->get('first_name'),
            $row->get('last_name'),
            $row->get('course_code'),
            $row->get('role'),
            null,
            null,
            $row->get('status'),
            null,
            $violation->reason->value,
            $violation->detail,
            json_encode($row->fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
        $this->flushIfFull();
    }

    private function flushIfFull(): void
    {
        if (count($this->batch) >= self::BATCH) {
            $this->flush();
        }
    }

    private function flush(): void
    {
        if ($this->batch === []) {
            return;
        }
        try {
            $this->pdo->pgsqlCopyFromArray('stage', $this->batch, "\t", '\\\\N', self::STAGE_COLUMNS);
        } catch (PDOException $e) {
            throw self::translate($e, $this->log);
        }
        $this->batch = [];
    }

    /**
     * 1 line of COPY text format. Escapes backslash, tab, CR and LF; NULL is \N.
     *
     * @param list<?string> $values
     */
    private static function copyLine(array $values): string
    {
        return implode("\t", array_map(
            static fn (?string $v): string => $v === null
                ? '\\N'
                : strtr($v, ['\\' => '\\\\', "\t" => '\\t', "\n" => '\\n', "\r" => '\\r']),
            $values,
        ));
    }

    public function classify(): void
    {
        $this->flush();
        $this->guard(function (): void {
            $this->pdo->exec('CREATE INDEX ON stage (email, course_code)');
            $this->pdo->exec('ANALYZE stage');
            $this->pdo->exec(sprintf(self::PLAN_SQL, $this->schemaExists ? self::STORED_FROM_SCHEMA : self::STORED_EMPTY));
            $this->pdo->exec('CREATE UNIQUE INDEX ON plan (line)');
        });
        $this->classified = true;
    }

    /** @return Generator<RowOutcome> */
    public function outcomes(): Generator
    {
        $this->requireClassified();
        try {
            $this->pdo->exec('DECLARE plan_rows NO SCROLL CURSOR FOR SELECT line, action, reason, detail FROM plan ORDER BY line');
            do {
                $statement = $this->pdo->query('FETCH FORWARD ' . self::BATCH . ' FROM plan_rows');
                $rows = $statement === false ? [] : $statement->fetchAll(PDO::FETCH_NUM);
                foreach ($rows as $row) {
                    [$line, $action, $reason, $detail] = is_array($row) ? $row : [0, '', '', ''];
                    yield new RowOutcome(
                        self::int($line),
                        Action::from(self::str($action)),
                        ReasonCode::from(self::str($reason)),
                        self::str($detail),
                    );
                }
            } while (count($rows) === self::BATCH);
            $this->pdo->exec('CLOSE plan_rows');
        } catch (PDOException $e) {
            throw self::translate($e, $this->log);
        }
    }

    public function removalCount(): int
    {
        if (!$this->schemaExists) {
            return 0;
        }

        return $this->guard(function (): int {
            $statement = $this->pdo->query('SELECT count(*) ' . self::REMOVALS_WHERE);

            return $statement === false ? 0 : self::int($statement->fetchColumn());
        });
    }

    public function removals(int $limit): array
    {
        if (!$this->schemaExists) {
            return [];
        }

        return $this->guard(function () use ($limit): array {
            $statement = $this->pdo->prepare(
                'SELECT p.email, e.course_code, e.role ' . self::REMOVALS_WHERE . ' ORDER BY p.email, e.course_code LIMIT :limit',
            );
            $statement->bindValue('limit', $limit, PDO::PARAM_INT);
            $statement->execute();
            $removals = [];
            foreach ($statement->fetchAll(PDO::FETCH_NUM) as $row) {
                [$email, $course, $role] = is_array($row) ? $row : ['', '', ''];
                $removals[] = new Removal(self::str($email), self::str($course), self::str($role));
            }

            return $removals;
        });
    }

    public function apply(): void
    {
        if ($this->mode !== ImportMode::Apply) {
            throw new LogicException('apply() needs Apply mode.');
        }
        $this->requireClassified();
        $this->guard(function (): void {
            // Removals first: the NOT EXISTS check reads the stage table only, so the order is safe.
            $deleted = $this->pdo->exec('DELETE FROM enrolments e USING people p WHERE e.person_id = p.id AND '
                . 'EXISTS (SELECT 1 FROM stage WHERE reject_reason IS NULL) AND '
                . 'NOT EXISTS (SELECT 1 FROM stage s WHERE s.email = p.email AND s.course_code = e.course_code)');
            $people = $this->pdo->exec(self::UPSERT_PEOPLE);
            $enrolments = $this->pdo->exec(self::UPSERT_ENROLMENTS);
            $this->log->info('import.written', ['people' => $people, 'enrolments' => $enrolments, 'removed' => $deleted]);
        });
    }

    public function saveRun(string $runId, string $fileSha256, ImportSummary $summary, array $removals, string $status): void
    {
        $document = $summary->toArray() + ['removal_sample' => array_map(
            static fn (Removal $r): array => ['email' => $r->email, 'course_code' => $r->courseCode, 'role' => $r->role],
            $removals,
        )];
        $this->guard(function () use ($runId, $fileSha256, $document, $status): void {
            $this->pdo->prepare(
                'INSERT INTO import_runs (id, file_sha256, status, summary, applied_at)
                 VALUES (:id, :sha, :status, CAST(:summary AS jsonb), CASE WHEN :status_check = \'applied\' THEN now() END)
                 ON CONFLICT (id) DO UPDATE SET status = EXCLUDED.status, summary = EXCLUDED.summary, applied_at = EXCLUDED.applied_at',
            )->execute([
                'id' => $runId,
                'sha' => $fileSha256,
                'status' => $status,
                'status_check' => $status,
                'summary' => json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
            $this->pdo->prepare('DELETE FROM import_rows WHERE run_id = :id')->execute(['id' => $runId]);
            $this->pdo->prepare(
                'INSERT INTO import_rows (run_id, line, action, reason, detail, raw)
                 SELECT :id, p.line, p.action, p.reason, p.detail, s.raw FROM plan p JOIN stage s ON s.line = p.line',
            )->execute(['id' => $runId]);
        });
    }

    public function claimRun(string $runId): bool
    {
        return $this->guard(function () use ($runId): bool {
            $statement = $this->pdo->prepare(
                "UPDATE import_runs SET status = 'applied', applied_at = now() WHERE id = :id AND status = 'previewed'",
            );
            $statement->execute(['id' => $runId]);

            return $statement->rowCount() === 1;
        });
    }

    public function finish(): void
    {
        if (!$this->open) {
            return;
        }
        $this->open = false;
        $this->guard(function (): void {
            if ($this->mode === ImportMode::DryRun) {
                $this->pdo->rollBack();
            } else {
                $this->pdo->commit();
            }
        });
    }

    public function abort(): void
    {
        $this->open = false;
        try {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        } catch (PDOException) {
            // The connection is already broken; the server rolls back on disconnect.
        }
    }

    private function requireClassified(): void
    {
        if (!$this->classified) {
            throw new LogicException('Call classify() first.');
        }
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function guard(callable $work): mixed
    {
        try {
            return $work();
        } catch (PDOException $e) {
            throw self::translate($e, $this->log);
        }
    }

    /** Full detail goes to the log only. The exception message is safe to show. */
    private static function translate(PDOException $e, ImportLog $log): ImportBusy|DatabaseUnavailable
    {
        $sqlState = (string) $e->getCode();
        $log->error('db.error', ['sqlstate' => $sqlState, 'message' => $e->getMessage()]);
        if ($sqlState === '55P03') {
            return new ImportBusy('Another import is running. Try again when it has finished.', 0, $e);
        }

        return new DatabaseUnavailable('A database error stopped the import. Nothing was changed.', 0, $e);
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
