<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Postgres;

use EnrolmentSync\Application\Port\DatabaseUnavailable;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\SchemaInstaller;
use InvalidArgumentException;
use PDOException;

/**
 * Runs as the migrator role (owns the schema). Grants only data access to the app role:
 * the app role cannot change the schema (least privilege).
 */
final readonly class PgSchemaInstaller implements SchemaInstaller
{
    private const TABLES = ['people', 'enrolments', 'import_runs', 'import_rows'];
    private const SEQUENCES = ['people_id_seq', 'enrolments_id_seq'];
    private const LOCK_KEY = 732_451_002;

    public function __construct(
        private PdoConnectionFactory $migratorConnections,
        private string $appRole,
        private ImportLog $log,
    ) {
        // A role name cannot be a bound parameter, so it must be a plain identifier.
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $appRole) !== 1) {
            throw new InvalidArgumentException('DB_APP_USER must be a plain lower-case identifier.');
        }
    }

    public function install(): void
    {
        $pdo = $this->migratorConnections->connect();
        try {
            $pdo->beginTransaction();
            // 2 create-schema runs at the same time must not race on CREATE IF NOT EXISTS.
            $pdo->prepare('SELECT pg_advisory_xact_lock(:key)')->execute(['key' => self::LOCK_KEY]);
            foreach (SchemaSql::STATEMENTS as $statement) {
                $pdo->exec($statement);
            }
            foreach (self::TABLES as $table) {
                $pdo->exec(sprintf('GRANT SELECT, INSERT, UPDATE, DELETE ON %s TO %s', $table, $this->appRole));
            }
            foreach (self::SEQUENCES as $sequence) {
                $pdo->exec(sprintf('GRANT USAGE, SELECT ON SEQUENCE %s TO %s', $sequence, $this->appRole));
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->log->error('db.error', ['sqlstate' => (string) $e->getCode(), 'message' => $e->getMessage()]);

            throw new DatabaseUnavailable('Creating the schema failed.', 0, $e);
        }
    }
}
