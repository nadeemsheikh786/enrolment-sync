<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use EnrolmentSync\Application\Dto\ImportResult;
use EnrolmentSync\Application\Port\ImportDatabase;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\ImportMode;
use EnrolmentSync\Application\Port\ImportRunStore;
use EnrolmentSync\Application\Port\OutcomeSink;
use EnrolmentSync\Application\Port\PreviewTokenIssuer;
use EnrolmentSync\Application\Port\RowSource;
use EnrolmentSync\Application\Port\TokenCheck;
use Throwable;

/**
 * Apply after review (UI, MCP). Checks, in order:
 * the run exists, the token is valid and not expired, the file is the reviewed file,
 * and the run was not applied before (single use, checked inside the locked transaction).
 */
final readonly class ApplyReviewedImport
{
    public function __construct(
        private ImportDatabase $database,
        private ImportPipeline $pipeline,
        private ImportRunStore $runs,
        private PreviewTokenIssuer $tokens,
        private ImportLog $log,
    ) {
    }

    public function execute(string $runId, string $token, RowSource $source, string $fileSha256, OutcomeSink $sink): ImportResult
    {
        $run = $this->runs->find($runId);
        if ($run === null) {
            throw new ApplyRefused('run_not_found', 'The import run does not exist or has expired.');
        }

        match ($this->tokens->verify($token, $runId, $run->fileSha256)) {
            TokenCheck::Valid => null,
            TokenCheck::Expired => throw new ApplyRefused('token_expired', 'The preview token has expired. Preview the file again.'),
            TokenCheck::Invalid => throw new ApplyRefused('token_invalid', 'The preview token is not valid for this run.'),
        };

        if (!hash_equals($run->fileSha256, $fileSha256)) {
            throw new ApplyRefused('file_changed', 'The file is not the file that was previewed.');
        }

        $session = $this->database->begin(ImportMode::Apply);
        try {
            if (!$session->claimRun($runId)) {
                throw new ApplyRefused('already_applied', 'This preview was already applied. Preview the file again.');
            }
            $result = $this->pipeline->plan($source, $session, $sink);
            $session->apply();
            $session->saveRun($runId, $fileSha256, $result->summary, $result->removals, 'applied');
            $session->finish();
        } catch (Throwable $e) {
            $session->abort();
            throw $e;
        }
        $this->log->info('import.applied', ['run_id' => $runId] + $result->summary->toArray()['actions']);

        return new ImportResult($result->summary, $result->removals, $runId);
    }
}
