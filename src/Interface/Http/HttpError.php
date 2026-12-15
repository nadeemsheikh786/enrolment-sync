<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

use RuntimeException;

/** An error with a safe code and message for the client. */
final class HttpError extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
