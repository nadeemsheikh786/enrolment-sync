<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Normalisation;

use Normalizer;

/**
 * Base clean-up for every field: Unicode NFC, no control characters,
 * no outer white space, 1 space between words.
 */
final class TextNormaliser
{
    public function normalise(string $value): string
    {
        $nfc = Normalizer::normalize($value, Normalizer::FORM_C);
        $value = is_string($nfc) ? $nfc : $value;
        // \p{Cc} = control characters (includes NUL, tab, CR, LF). They become a space, then collapse.
        $value = (string) preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', $value);

        return trim($value);
    }
}
