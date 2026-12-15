<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Cli;

use EnrolmentSync\Application\InvalidImportFile;
use EnrolmentSync\Application\Port\DatabaseUnavailable;
use EnrolmentSync\Application\Port\ImportBusy;
use EnrolmentSync\Config\Services;
use EnrolmentSync\Infrastructure\Report\JsonReportWriter;
use EnrolmentSync\Infrastructure\Report\TextReportWriter;
use EnrolmentSync\Infrastructure\Security\PathGuard;
use EnrolmentSync\Infrastructure\System\ConfigError;
use Throwable;

/**
 * CLI adapter. It parses arguments, calls 1 use case and maps the result to an exit code.
 * No business rules here. Reports go to stdout; messages and logs go to stderr.
 */
final readonly class SyncApplication
{
    private const USAGE = <<<'TXT'
        Usage:
          php bin/sync import --file <csv> [--dry-run] [--format=json|text]
          php bin/sync create-schema
          php bin/sync purge

        Exit codes: 0 ok, 1 some rows rejected, 2 bad arguments or file, 3 database error.
        TXT;

    /**
     * @param resource $stdout
     * @param resource $stderr
     */
    public function __construct(
        private Services $services,
        private mixed $stdout,
        private mixed $stderr,
    ) {
    }

    /** @param list<string> $argv without the script name */
    public function run(array $argv): ExitCode
    {
        try {
            return match ($argv[0] ?? '') {
                'import' => $this->import(ImportOptions::parse(array_slice($argv, 1))),
                'create-schema' => $this->createSchema(array_slice($argv, 1)),
                'purge' => $this->purge(array_slice($argv, 1)),
                '--help', '-h', 'help' => $this->help(),
                '' => throw new UsageError('No command given.'),
                default => throw new UsageError(sprintf('Unknown command "%s".', $argv[0])),
            };
        } catch (UsageError $e) {
            return $this->fail(ExitCode::BadInput, $e->getMessage() . "\n\n" . self::USAGE);
        } catch (InvalidImportFile | ConfigError $e) {
            return $this->fail(ExitCode::BadInput, $e->getMessage());
        } catch (ImportBusy | DatabaseUnavailable $e) {
            return $this->fail(ExitCode::DatabaseError, $e->getMessage());
        } catch (Throwable $e) {
            $this->services->log()->error('cli.unexpected', ['type' => $e::class, 'message' => $e->getMessage()]);

            return $this->fail(ExitCode::DatabaseError, 'Unexpected error. Nothing was changed. See the log for details.');
        }
    }

    private function import(ImportOptions $options): ExitCode
    {
        $path = (new PathGuard())->resolve($options->file);
        $source = $this->services->rowSource($path);
        $sink = $options->format === 'json'
            ? new JsonReportWriter($this->stdout)
            : new TextReportWriter($this->stdout, $options->dryRun);

        $result = $options->dryRun
            ? $this->services->previewImport()->execute($source, $sink)
            : $this->services->applyImport()->execute($source, $sink);

        return $result->summary->rejected() > 0 ? ExitCode::RowsRejected : ExitCode::Ok;
    }

    /** @param list<string> $args */
    private function createSchema(array $args): ExitCode
    {
        $this->noArguments('create-schema', $args);
        $this->services->createSchema()->execute();
        fwrite($this->stderr, "Schema is ready.\n");

        return ExitCode::Ok;
    }

    /** @param list<string> $args */
    private function purge(array $args): ExitCode
    {
        $this->noArguments('purge', $args);
        $count = $this->services->purgeImports()->execute();
        fwrite($this->stderr, sprintf("Purged %d import runs.\n", $count));

        return ExitCode::Ok;
    }

    private function help(): ExitCode
    {
        fwrite($this->stdout, self::USAGE . "\n");

        return ExitCode::Ok;
    }

    /** @param list<string> $args */
    private function noArguments(string $command, array $args): void
    {
        if ($args !== []) {
            throw new UsageError(sprintf('%s takes no arguments.', $command));
        }
    }

    private function fail(ExitCode $code, string $message): ExitCode
    {
        fwrite($this->stderr, 'Error: ' . $message . "\n");

        return $code;
    }
}
