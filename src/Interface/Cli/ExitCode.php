<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Cli;

/** Decision D15. */
enum ExitCode: int
{
    case Ok = 0;
    case RowsRejected = 1;
    case BadInput = 2;
    case DatabaseError = 3;
}
