<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

enum TokenCheck
{
    case Valid;
    case Invalid;
    case Expired;
}
