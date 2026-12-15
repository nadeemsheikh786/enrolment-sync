<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use RuntimeException;

/** Any database failure. The message is safe to show; details go to the log only. */
final class DatabaseUnavailable extends RuntimeException
{
}
