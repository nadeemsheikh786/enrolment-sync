<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

interface SchemaInstaller
{
    /** Creates tables and grants if they do not exist. Idempotent. */
    public function install(): void;
}
