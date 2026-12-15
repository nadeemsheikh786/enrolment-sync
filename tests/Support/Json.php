<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

/** Typed access to decoded JSON in tests, by dot path ("result.tools", "summary.actions.create"). */
final class Json
{
    /** @param array<mixed> $data */
    public static function at(array $data, string $path): mixed
    {
        $value = $data;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }

    /** @param array<mixed> $data */
    public static function text(array $data, string $path): string
    {
        $value = self::at($data, $path);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    public static function list(array $data, string $path): array
    {
        $value = self::at($data, $path);

        return is_array($value) ? $value : [];
    }
}
