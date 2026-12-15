<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

use EnrolmentSync\Application\InvalidImportFile;
use EnrolmentSync\Domain\Model\RawRow;

/** Reads data rows 1 at a time. Implementations must never load the whole file. */
interface RowSource
{
    /**
     * @return iterable<RawRow>
     *
     * @throws InvalidImportFile
     */
    public function rows(): iterable;
}
