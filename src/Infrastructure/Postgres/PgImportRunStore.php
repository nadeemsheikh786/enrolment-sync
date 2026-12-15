<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Postgres;

use EnrolmentSync\Application\Dto\ImportRun;
use EnrolmentSync\Application\Dto\RowPage;
use EnrolmentSync\Application\Port\DatabaseUnavailable;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\ImportRunStore;
use EnrolmentSync\Domain\Classification\Action;
use EnrolmentSync\Domain\Classification\ReasonCode;
use Generator;
use PDO;
use PDOException;

final class PgImportRunStore implements ImportRunStore
{
    private const BATCH = 5000;
    private ?PDO $pdo = null;

    public function __construct(
        private readonly PdoConnectionFactory $connections,
        private readonly ImportLog $log,
    ) {
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= $this->connections->connect();
    }

    public function find(string $runId): ?ImportRun
    {
        return $this->guard(function () use ($runId): ?ImportRun {
            $statement = $this->pdo()->prepare(
                'SELECT id, file_sha256, status, summary, created_at FROM import_runs WHERE id = :id',
            );
            $statement->execute(['id' => $runId]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
            $decoded = json_decode(self::str($row['summary']), true, 512, JSON_THROW_ON_ERROR);
            $summary = [];
            foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
                $summary[(string) $key] = $value;
            }

            return new ImportRun(
                self::str($row['id']),
                self::str($row['file_sha256']),
                self::str($row['status']),
                $summary,
                self::str($row['created_at']),
            );
        });
    }

    public function rows(string $runId, ?Action $action, ?ReasonCode $reason, int $page, int $perPage): RowPage
    {
        return $this->guard(function () use ($runId, $action, $reason, $page, $perPage): RowPage {
            // Optional filters as "parameter IS NULL OR column = parameter": the SQL text stays constant.
            $where = 'run_id = :id AND (CAST(:action AS text) IS NULL OR action = :action2) '
                . 'AND (CAST(:reason AS text) IS NULL OR reason = :reason2)';
            $params = [
                'id' => $runId,
                'action' => $action?->value, 'action2' => $action?->value,
                'reason' => $reason?->value, 'reason2' => $reason?->value,
            ];

            $count = $this->pdo()->prepare('SELECT count(*) FROM import_rows WHERE ' . $where);
            $count->execute($params);
            $total = self::int($count->fetchColumn());

            $statement = $this->pdo()->prepare(
                'SELECT line, action, reason, detail, raw FROM import_rows WHERE ' . $where
                . ' ORDER BY line LIMIT :limit OFFSET :offset',
            );
            foreach ($params as $name => $value) {
                $statement->bindValue($name, $value, $value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            }
            $statement->bindValue('limit', $perPage, PDO::PARAM_INT);
            $statement->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
            $statement->execute();

            $rows = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rows[] = [
                    'line' => self::int($row['line']),
                    'action' => self::str($row['action']),
                    'reason' => self::str($row['reason']),
                    'detail' => self::str($row['detail']),
                    'raw' => self::raw($row['raw']),
                ];
            }

            return new RowPage($rows, $total, $page, $perPage);
        });
    }

    /** Keyset paging by line: constant memory for any number of rejected rows. */
    public function rejects(string $runId): Generator
    {
        $last = 0;
        do {
            $rows = $this->guard(function () use ($runId, $last): array {
                $statement = $this->pdo()->prepare(
                    "SELECT line, reason, detail, raw FROM import_rows
                     WHERE run_id = :id AND action IN ('skip', 'conflict') AND line > :last
                     ORDER BY line LIMIT :limit",
                );
                $statement->bindValue('id', $runId);
                $statement->bindValue('last', $last, PDO::PARAM_INT);
                $statement->bindValue('limit', self::BATCH, PDO::PARAM_INT);
                $statement->execute();

                return $statement->fetchAll(PDO::FETCH_ASSOC);
            });
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $last = self::int($row['line']);
                yield ['line' => $last, 'reason' => self::str($row['reason']), 'detail' => self::str($row['detail']), 'raw' => self::raw($row['raw'])];
            }
        } while (count($rows) === self::BATCH);
    }

    /** @return list<string> */
    public function purgeOlderThan(int $hours): array
    {
        return $this->guard(function () use ($hours): array {
            $statement = $this->pdo()->prepare(
                'DELETE FROM import_runs WHERE created_at < now() - make_interval(hours => :hours) RETURNING id',
            );
            $statement->bindValue('hours', $hours, PDO::PARAM_INT);
            $statement->execute();

            return array_values(array_map(self::str(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
        });
    }

    /** @return array<string, string> */
    private static function raw(mixed $json): array
    {
        $decoded = json_decode(self::str($json), true, 512, JSON_THROW_ON_ERROR);
        $raw = [];
        if (is_array($decoded)) {
            foreach ($decoded as $key => $value) {
                $raw[(string) $key] = self::str($value);
            }
        }

        return $raw;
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
            $this->log->error('db.error', ['sqlstate' => (string) $e->getCode(), 'message' => $e->getMessage()]);

            throw new DatabaseUnavailable('A database error occurred.', 0, $e);
        }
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
