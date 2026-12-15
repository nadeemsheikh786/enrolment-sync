<?php

declare(strict_types=1);

namespace EnrolmentSync\Config;

use EnrolmentSync\Application\ApplyImport;
use EnrolmentSync\Application\ApplyReviewedImport;
use EnrolmentSync\Application\CreateSchema;
use EnrolmentSync\Application\ImportPipeline;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\RowSource;
use EnrolmentSync\Application\PreviewImport;
use EnrolmentSync\Application\PurgeImports;
use EnrolmentSync\Application\ReviewImport;
use EnrolmentSync\Domain\Normalisation\LocalDateTimeParser;
use EnrolmentSync\Domain\Normalisation\RowNormaliser;
use EnrolmentSync\Domain\Validation\RecordFactory;
use EnrolmentSync\Domain\Validation\RuleChain;
use EnrolmentSync\Infrastructure\Csv\CsvLimits;
use EnrolmentSync\Infrastructure\Csv\StreamingCsvSource;
use EnrolmentSync\Infrastructure\Postgres\PdoConnectionFactory;
use EnrolmentSync\Infrastructure\Postgres\PgImportDatabase;
use EnrolmentSync\Infrastructure\Postgres\PgImportRunStore;
use EnrolmentSync\Infrastructure\Postgres\PgSchemaInstaller;
use EnrolmentSync\Infrastructure\Security\HmacPreviewTokenIssuer;
use EnrolmentSync\Infrastructure\Storage\LocalUploadStore;
use EnrolmentSync\Infrastructure\System\EnvConfig;
use EnrolmentSync\Infrastructure\System\JsonLog;
use EnrolmentSync\Infrastructure\System\SystemClock;

/**
 * The composition root: the only place that knows the concrete classes.
 * Manual wiring, no container: every object and its dependencies are visible here.
 * Each method builds what 1 entry point needs, so the CLI never needs the API secret.
 */
final class Services
{
    private ?ImportLog $log = null;

    public function __construct(private readonly EnvConfig $config)
    {
    }

    public function config(): EnvConfig
    {
        return $this->config;
    }

    public function log(): ImportLog
    {
        return $this->log ??= new JsonLog(null, $this->config->logLevel());
    }

    public function rowSource(string $path): RowSource
    {
        return new StreamingCsvSource($path, $this->log(), new CsvLimits(maxRows: $this->config->maxRows()));
    }

    private function pipeline(): ImportPipeline
    {
        $parser = new LocalDateTimeParser();

        return new ImportPipeline(new RowNormaliser(), new RecordFactory(RuleChain::standard($parser), $parser), $this->log());
    }

    private function database(): PgImportDatabase
    {
        return new PgImportDatabase(new PdoConnectionFactory($this->config->appDatabase()), $this->log());
    }

    private function runStore(): PgImportRunStore
    {
        return new PgImportRunStore(new PdoConnectionFactory($this->config->appDatabase()), $this->log());
    }

    private function tokens(): HmacPreviewTokenIssuer
    {
        return new HmacPreviewTokenIssuer($this->config->previewTokenSecret(), $this->config->previewTokenTtlMinutes(), new SystemClock());
    }

    public function previewImport(): PreviewImport
    {
        return new PreviewImport($this->database(), $this->pipeline());
    }

    public function applyImport(): ApplyImport
    {
        return new ApplyImport($this->database(), $this->pipeline(), $this->log());
    }

    public function reviewImport(): ReviewImport
    {
        return new ReviewImport($this->database(), $this->pipeline(), $this->tokens());
    }

    public function applyReviewedImport(): ApplyReviewedImport
    {
        return new ApplyReviewedImport($this->database(), $this->pipeline(), $this->runStore(), $this->tokens(), $this->log());
    }

    public function createSchema(): CreateSchema
    {
        $installer = new PgSchemaInstaller(new PdoConnectionFactory($this->config->migratorDatabase()), $this->config->appRole(), $this->log());

        return new CreateSchema($installer, $this->log());
    }

    public function runs(): PgImportRunStore
    {
        return $this->runStore();
    }

    public function uploads(): LocalUploadStore
    {
        return new LocalUploadStore($this->config->uploadDir());
    }

    public function databaseIsUp(): bool
    {
        try {
            (new PdoConnectionFactory($this->config->appDatabase()))->connect()->query('SELECT 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function purgeImports(): PurgeImports
    {
        return new PurgeImports($this->runStore(), $this->uploads(), $this->log(), $this->config->retentionHours());
    }
}
