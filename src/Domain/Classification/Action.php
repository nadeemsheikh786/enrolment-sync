<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Classification;

enum Action: string
{
    case Create = 'create';
    case Update = 'update';
    case Unchanged = 'unchanged';
    case Skip = 'skip';
    case Conflict = 'conflict';

    /** True when the row needs a fix in the source file. */
    public function isRejected(): bool
    {
        return $this === self::Skip || $this === self::Conflict;
    }

    /** True when apply writes this row. */
    public function writes(): bool
    {
        return $this === self::Create || $this === self::Update;
    }
}
