<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Normalisation;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Parses an ISO-8601 local date-time of the institution (no offset) and returns it in UTC.
 *
 * Accepted: 2026-03-11T09:00:00, 2026-03-11 09:00:00, 2026-03-11T09:00, 2026-03-11,
 *           optional fraction of a second (2026-03-11T09:00:00.5).
 * Rejected: any offset or Z (decision D6), impossible dates (2026-02-30),
 *           local times in the DST gap (decision D7).
 * DST overlap: the earlier instant (decision D7).
 */
final class LocalDateTimeParser
{
    private const PATTERN = '/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.(\d{1,6}))?)?)?$/';

    private readonly DateTimeZone $utc;

    public function __construct(private readonly DateTimeZone $localZone = new DateTimeZone('Pacific/Auckland'))
    {
        $this->utc = new DateTimeZone('UTC');
    }

    /** @throws InvalidLocalDateTime */
    public function parse(string $value): DateTimeImmutable
    {
        if (preg_match(self::PATTERN, $value, $m) !== 1) {
            throw new InvalidLocalDateTime('Expected a local date-time like 2026-03-11T09:00:00 with no offset.');
        }

        [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $hour = (int) ($m[4] ?? 0);
        $minute = (int) ($m[5] ?? 0);
        $second = (int) ($m[6] ?? 0);
        $micro = (int) str_pad($m[7] ?? '0', 6, '0');

        if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            throw new InvalidLocalDateTime('The date or time does not exist.');
        }

        $wallClock = sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
        $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $wallClock, $this->localZone);
        if ($local === false) {
            throw new InvalidLocalDateTime('The date or time does not exist.');
        }

        // DST gap: PHP silently moves a missing local time forward. A round trip detects it.
        if ($local->format('Y-m-d H:i:s') !== $wallClock) {
            throw new InvalidLocalDateTime('The local time does not exist (daylight saving change).');
        }

        // DST overlap: the same wall-clock time also exists 1 hour earlier. Take the earlier instant.
        $earlier = $local->setTimestamp($local->getTimestamp() - 3600);
        if ($earlier->format('Y-m-d H:i:s') === $wallClock) {
            $local = $earlier;
        }

        return $local->setTimezone($this->utc)->modify(sprintf('+%d microseconds', $micro));
    }
}
