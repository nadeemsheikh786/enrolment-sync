<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Model;

use InvalidArgumentException;

/**
 * A normalised email address. It identifies a person.
 * Once built, the value is always valid.
 */
final readonly class Email
{
    /** RFC 5321 limits a usable address path to 254 characters. */
    public const MAX_LENGTH = 254;

    private function __construct(public string $value)
    {
    }

    public static function fromString(string $raw): self
    {
        $value = self::normalise($raw);
        if (!self::isValid($value)) {
            throw new InvalidArgumentException('Invalid email address.');
        }

        return new self($value);
    }

    /** Trim and lowercase. Dots and +tags are kept, because they can be part of a real address. */
    public static function normalise(string $raw): string
    {
        return mb_strtolower(trim($raw), 'UTF-8');
    }

    public static function isValid(string $normalised): bool
    {
        if ($normalised === '' || mb_strlen($normalised, 'UTF-8') > self::MAX_LENGTH) {
            return false;
        }

        return filter_var($normalised, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false;
    }

    /** Masked form for logs, for example j***@example.com. */
    public static function mask(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '***';
        }

        return mb_substr($email, 0, 1, 'UTF-8') . '***' . substr($email, $at);
    }
}
