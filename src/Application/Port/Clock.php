<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use DateTimeImmutable;

interface Clock
{
    public function now(): DateTimeImmutable;
}
