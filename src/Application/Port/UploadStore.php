<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

/** Keeps uploaded files outside the web root, named by run id (never by the client file name). */
interface UploadStore
{
    /** Moves a received temporary file into the store. Returns the stored path. */
    public function keep(string $runId, string $temporaryPath): string;

    /** Path of the stored file for a run, or null if it does not exist (expired or purged). */
    public function pathFor(string $runId): ?string;

    /** Returns the number of files deleted. */
    public function purgeOlderThan(int $hours): int;
}
