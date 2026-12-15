<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

interface ImportDatabase
{
    /**
     * Starts 1 transaction. In Apply mode, it also takes the import lock,
     * so 2 imports never write at the same time.
     *
     * @throws ImportBusy when another import holds the lock for too long
     * @throws DatabaseUnavailable
     */
    public function begin(ImportMode $mode): ImportSession;
}
