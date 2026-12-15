<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use RuntimeException;

/**
 * A file-level problem: the whole import stops (CLI exit code 2).
 * The message is safe to show to the user: it never contains row data.
 */
final class InvalidImportFile extends RuntimeException
{
}
