<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Dto;

use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\Removal;

final readonly class ImportResult
{
    /** @param list<Removal> $removals a sample, at most ImportPipeline::REMOVAL_SAMPLE */
    public function __construct(
        public ImportSummary $summary,
        public array $removals,
        public ?string $runId = null,
        public ?string $token = null,
    ) {
    }
}
