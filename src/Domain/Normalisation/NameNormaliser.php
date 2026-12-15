<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Normalisation;

/**
 * Decision D4: change case only when the source lost case information
 * (the whole name is upper case or lower case). Mixed case is kept as typed.
 */
final class NameNormaliser
{
    public function normalise(string $name): string
    {
        $upper = mb_strtoupper($name, 'UTF-8');
        $lower = mb_strtolower($name, 'UTF-8');
        $hasLetters = $upper !== $lower;
        if (!$hasLetters || ($name !== $upper && $name !== $lower)) {
            return $name;
        }

        // Title case each part. A letter after a space, hyphen or apostrophe starts a new part:
        // "O'BRIEN" -> "O'Brien", "MARY-JANE" -> "Mary-Jane".
        return (string) preg_replace_callback(
            "/(^|[\\s\\-'’])(\\p{L})(\\p{L}*)/u",
            static fn (array $m): string => $m[1] . mb_strtoupper($m[2], 'UTF-8') . mb_strtolower($m[3], 'UTF-8'),
            $lower,
        );
    }
}
