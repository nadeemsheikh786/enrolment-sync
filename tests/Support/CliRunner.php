<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

/** Runs the real bin/sync in a child process against the test database. */
final class CliRunner
{
    /**
     * @param list<string>          $args
     * @param array<string, string> $env  extra environment variables
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    public static function run(array $args, array $env = []): array
    {
        $process = self::start($args, $env);

        return self::wait($process);
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $env
     *
     * @return array{proc: resource, out: string, err: string}
     */
    public static function start(array $args, array $env = []): array
    {
        $db = TestDatabase::config();
        $migrator = TestDatabase::migratorConfig();
        $base = [
            'PATH' => (string) getenv('PATH'),
            'DB_HOST' => $db->host, 'DB_PORT' => (string) $db->port, 'DB_NAME' => $db->database,
            'DB_APP_USER' => $db->user, 'DB_APP_PASSWORD' => $db->password,
            'DB_MIGRATOR_USER' => $migrator->user, 'DB_MIGRATOR_PASSWORD' => $migrator->password,
            'LOG_LEVEL' => 'info',
            'SYNC_DOTENV' => '0', // tests must not depend on a developer's .env file
        ];
        $command = array_merge([PHP_BINARY, '-d', 'memory_limit=128M', dirname(__DIR__, 2) . '/bin/sync'], $args);
        // Output goes to files, not pipes. With pipes, a child that fills its pipe buffer blocks
        // while it holds the import lock, and a parallel child then times out (see notes/ai-log.md).
        $out = (string) tempnam(sys_get_temp_dir(), 'out');
        $err = (string) tempnam(sys_get_temp_dir(), 'err');
        $proc = proc_open($command, [1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes, dirname(__DIR__, 2), array_merge($base, $env));
        if (!is_resource($proc)) {
            throw new \RuntimeException('Cannot start bin/sync.');
        }

        return ['proc' => $proc, 'out' => $out, 'err' => $err];
    }

    /**
     * @param array{proc: resource, out: string, err: string} $process
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    public static function wait(array $process): array
    {
        $exit = proc_close($process['proc']);
        $result = ['exit' => $exit, 'stdout' => (string) file_get_contents($process['out']), 'stderr' => (string) file_get_contents($process['err'])];
        unlink($process['out']);
        unlink($process['err']);

        return $result;
    }

    /** @return list<string> the "action" of every row in a --format=json output */
    public static function actions(string $json): array
    {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $actions = [];
        foreach (is_array($decoded) && is_array($decoded['rows'] ?? null) ? $decoded['rows'] : [] as $row) {
            $actions[] = is_array($row) && is_string($row['action'] ?? null) ? $row['action'] : '';
        }

        return $actions;
    }
}
