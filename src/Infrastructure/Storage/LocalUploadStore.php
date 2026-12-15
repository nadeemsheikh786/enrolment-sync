<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Storage;

use EnrolmentSync\Application\Port\UploadStore;
use InvalidArgumentException;
use RuntimeException;

/** Uploaded files live outside the web root as <run-uuid>.csv. The client file name is never used. */
final readonly class LocalUploadStore implements UploadStore
{
    public function __construct(private string $directory)
    {
    }

    public function keep(string $runId, string $temporaryPath): string
    {
        $target = $this->path($runId);
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('The upload folder cannot be created.');
        }
        if (!rename($temporaryPath, $target) && !(copy($temporaryPath, $target) && unlink($temporaryPath))) {
            throw new RuntimeException('The uploaded file cannot be stored.');
        }
        chmod($target, 0600);

        return $target;
    }

    public function pathFor(string $runId): ?string
    {
        $path = $this->path($runId);

        return is_file($path) ? $path : null;
    }

    public function purgeOlderThan(int $hours): int
    {
        $deleted = 0;
        $limit = time() - $hours * 3600;
        foreach (glob(rtrim($this->directory, '/') . '/*.csv') ?: [] as $file) {
            if (filemtime($file) < $limit && unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private function path(string $runId): string
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $runId) !== 1) {
            throw new InvalidArgumentException('Run id must be a UUID.');
        }

        return rtrim($this->directory, '/') . '/' . $runId . '.csv';
    }
}
