<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Model;

enum Status: string
{
    case Active = 'active';
    case Suspended = 'suspended';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }
}
