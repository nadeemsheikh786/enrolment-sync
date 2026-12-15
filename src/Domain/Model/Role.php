<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Model;

enum Role: string
{
    case Student = 'student';
    case Teacher = 'teacher';
    case Assistant = 'assistant';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
