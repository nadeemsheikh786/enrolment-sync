<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

use DateTimeImmutable;
use EnrolmentSync\Application\Port\Clock;

final class FixedClock implements Clock
{
    public function __construct(public DateTimeImmutable $now = new DateTimeImmutable('2026-12-15T00:00:00Z'))
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
