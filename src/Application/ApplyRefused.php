<?php

declare(strict_types=1);

namespace EnrolmentSync\Application;

use RuntimeException;

/** Apply was refused before anything was written. The code is safe to show. */
final class ApplyRefused extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
