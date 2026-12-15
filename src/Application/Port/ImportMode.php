<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

enum ImportMode
{
    /** Plan only. The transaction always rolls back: nothing is written. */
    case DryRun;
    /** Plan and save the plan as an import run (for the UI and MCP). Enrolment data is not changed. */
    case Review;
    /** Plan and write, under the import lock, in 1 transaction. */
    case Apply;
}
