<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\System;

use EnrolmentSync\Infrastructure\Postgres\DatabaseConfig;

/**
 * Reads and validates configuration from environment variables. Nothing is hard-coded:
 * a missing or invalid value stops the program with a clear message (ConfigError).
 */
final readonly class EnvConfig
{
    /** @param array<string, string> $env */
    public function __construct(private array $env)
    {
    }

    public static function fromEnvironment(): self
    {
        $env = [];
        foreach (getenv() as $key => $value) {
            $env[(string) $key] = (string) $value;
        }

        return new self($env);
    }

    /** Loads KEY=VALUE lines from a .env file. Real environment variables win. */
    public static function loadDotEnv(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) === 1 && getenv($key) === false) {
                putenv($key . '=' . trim($value, "\"'"));
            }
        }
    }

    public function appDatabase(): DatabaseConfig
    {
        return new DatabaseConfig(
            host: $this->required('DB_HOST'),
            port: $this->int('DB_PORT', 5432, 1, 65535),
            database: $this->required('DB_NAME'),
            user: $this->required('DB_APP_USER'),
            password: $this->required('DB_APP_PASSWORD'),
            statementTimeoutMs: $this->int('DB_STATEMENT_TIMEOUT_MS', 300_000, 1000, 3_600_000),
            lockTimeoutMs: $this->int('DB_LOCK_TIMEOUT_MS', 10_000, 100, 600_000),
        );
    }

    public function migratorDatabase(): DatabaseConfig
    {
        return $this->appDatabase()->withUser($this->required('DB_MIGRATOR_USER'), $this->required('DB_MIGRATOR_PASSWORD'));
    }

    public function appRole(): string
    {
        return $this->required('DB_APP_USER');
    }

    public function maxRows(): int
    {
        return $this->int('MAX_ROWS', 500_000, 1, 10_000_000);
    }

    public function maxUploadBytes(): int
    {
        return $this->int('MAX_UPLOAD_MB', 50, 1, 1024) * 1024 * 1024;
    }

    public function retentionHours(): int
    {
        return $this->int('RETENTION_HOURS', 24, 1, 24 * 365);
    }

    public function uploadDir(): string
    {
        return $this->required('UPLOAD_DIR');
    }

    /** The app refuses to start the API or MCP server without a strong secret. */
    public function previewTokenSecret(): string
    {
        $secret = $this->required('PREVIEW_TOKEN_SECRET');
        if (strlen($secret) < 32) {
            throw new ConfigError('PREVIEW_TOKEN_SECRET must be at least 32 bytes.');
        }

        return $secret;
    }

    public function previewTokenTtlMinutes(): int
    {
        return $this->int('PREVIEW_TOKEN_TTL_MIN', 15, 1, 24 * 60);
    }

    public function apiToken(): ?string
    {
        $token = $this->env['API_TOKEN'] ?? '';
        if ($token === '') {
            return null;
        }
        if (strlen($token) < 16) {
            throw new ConfigError('API_TOKEN must be empty (off) or at least 16 characters.');
        }

        return $token;
    }

    public function corsOrigin(): string
    {
        return $this->env['CORS_ORIGIN'] ?? 'http://localhost:5173';
    }

    public function mcpAllowedDir(): string
    {
        return $this->required('MCP_ALLOWED_DIR');
    }

    public function logLevel(): string
    {
        $level = $this->env['LOG_LEVEL'] ?? 'info';

        return in_array($level, ['info', 'warning', 'error'], true) ? $level : 'info';
    }

    private function required(string $name): string
    {
        $value = $this->env[$name] ?? '';
        if ($value === '') {
            throw new ConfigError(sprintf('The environment variable %s is not set. See .env.example.', $name));
        }

        return $value;
    }

    private function int(string $name, int $default, int $min, int $max): int
    {
        $raw = $this->env[$name] ?? '';
        if ($raw === '') {
            return $default;
        }
        if (!ctype_digit($raw) || (int) $raw < $min || (int) $raw > $max) {
            throw new ConfigError(sprintf('%s must be a whole number from %d to %d.', $name, $min, $max));
        }

        return (int) $raw;
    }
}
