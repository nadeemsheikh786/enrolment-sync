<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use EnrolmentSync\Application\Dto\ImportRun;
use EnrolmentSync\Application\Dto\RowPage;
use EnrolmentSync\Domain\Classification\Action;
use EnrolmentSync\Domain\Classification\ReasonCode;

/** Read side for saved import runs (UI paging, rejects.csv, purge). Separate port: interface segregation. */
interface ImportRunStore
{
    public function find(string $runId): ?ImportRun;

    public function rows(string $runId, ?Action $action, ?ReasonCode $reason, int $page, int $perPage): RowPage;

    /** @return iterable<array{line: int, reason: string, detail: string, raw: array<string, string>}> */
    public function rejects(string $runId): iterable;

    /**
     * Deletes runs created more than the given number of hours ago.
     *
     * @return list<string> the run ids deleted
     */
    public function purgeOlderThan(int $hours): array;
}
