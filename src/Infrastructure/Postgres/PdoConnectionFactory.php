<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Postgres;

use EnrolmentSync\Application\Port\DatabaseUnavailable;
use PDO;
use PDOException;

/**
 * Opens PDO connections with safe settings: exceptions on error, real prepared statements
 * (no emulation), UTC session time zone, statement and lock timeouts.
 */
final readonly class PdoConnectionFactory
{
    public function __construct(private DatabaseConfig $config)
    {
    }

    public function connect(): PDO
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;application_name=enrolment-sync',
            $this->config->host,
            $this->config->port,
            $this->config->database,
        );
        try {
            $pdo = new PDO($dsn, $this->config->user, $this->config->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $e) {
            throw new DatabaseUnavailable('Cannot connect to the database.', 0, $e);
        }
        // Integers from config, so no injection is possible; SET does not accept bound parameters.
        $pdo->exec(sprintf(
            "SET TIME ZONE 'UTC'; SET statement_timeout = %d; SET lock_timeout = %d",
            $this->config->statementTimeoutMs,
            $this->config->lockTimeoutMs,
        ));

        return $pdo;
    }
}
