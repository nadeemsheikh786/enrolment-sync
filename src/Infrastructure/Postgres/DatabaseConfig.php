<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Postgres;

final readonly class DatabaseConfig
{
    public function __construct(
        public string $host,
        public int $port,
        public string $database,
        public string $user,
        public string $password,
        public int $statementTimeoutMs = 300_000,
        public int $lockTimeoutMs = 10_000,
    ) {
    }

    public function withUser(string $user, string $password): self
    {
        return new self($this->host, $this->port, $this->database, $user, $password, $this->statementTimeoutMs, $this->lockTimeoutMs);
    }
}
