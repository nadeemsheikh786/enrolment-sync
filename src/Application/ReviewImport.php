<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Dto\ImportResult;
use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Application\Port\ImportMode;
use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Application\Port\PreviewTokenIssuer;
use EnrolmentSync\Application\Port\RowSource;
use Throwable;

/**
 * Preview for a person or an agent (UI, MCP): saves the plan as an import run
 * and issues a single-use token. Apply needs this token.
 */
final readonly class ReviewImport
{
    public function __construct(
        private ImportDatabase $database,
        private ImportPipeline $pipeline,
        private PreviewTokenIssuer $tokens,
    ) {
    }

    public function execute(string $runId, RowSource $source, string $fileSha256, OutcomeSink $sink): ImportResult
    {
        $session = $this->database->begin(ImportMode::Review);
        try {
            $result = $this->pipeline->plan($source, $session, $sink);
            $session->saveRun($runId, $fileSha256, $result->summary, $result->removals, 'previewed');
            $session->finish();
        } catch (Throwable $e) {
            $session->abort();
            throw $e;
        }

        return new ImportResult($result->summary, $result->removals, $runId, $this->tokens->issue($runId, $fileSha256));
    }
}
