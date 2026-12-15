<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\System;

use DateTimeImmutable;
use DateTimeZone;
use EnrolmentSync\Application\Port\Clock;

final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
