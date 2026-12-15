<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Security;

use EnrolmentSync\Application\InvalidImportFile;

/**
 * Resolves a user-given path safely. Refuses directories, devices and missing files.
 * With a base folder (MCP), the resolved path must stay inside it: no "..", no symlink escape.
 */
final readonly class PathGuard
{
    public function __construct(private ?string $baseDir = null)
    {
    }

    public function resolve(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new InvalidImportFile('The file path is empty or not valid.');
        }
        if ($this->baseDir !== null && !str_starts_with($path, '/')) {
            $path = rtrim($this->baseDir, '/') . '/' . $path;
        }
        $real = realpath($path);
        if ($real === false) {
            throw new InvalidImportFile('The file does not exist.');
        }
        if ($this->baseDir !== null) {
            $base = realpath($this->baseDir);
            if ($base === false || !str_starts_with($real, rtrim($base, '/') . '/')) {
                throw new InvalidImportFile('The file is outside the allowed folder.');
            }
        }
        if (!is_file($real)) {
            throw new InvalidImportFile('The path is not a regular file.');
        }
        if (!is_readable($real)) {
            throw new InvalidImportFile('The file cannot be read.');
        }

        return $real;
    }
}
