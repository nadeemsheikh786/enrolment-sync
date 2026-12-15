<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit\Domain;

use EnrolmentSync\Domain\Normalisation\InvalidLocalDateTime;
use EnrolmentSync\Domain\Normalisation\LocalDateTimeParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocalDateTimeParserTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function validValues(): iterable
    {
        // March 2026: NZDT, UTC+13.
        yield 'T separator' => ['2026-03-11T09:00:00', '2026-03-10T20:00:00+00:00'];
        yield 'space separator' => ['2026-03-11 09:00:00', '2026-03-10T20:00:00+00:00'];
        yield 'no seconds' => ['2026-03-11T09:00', '2026-03-10T20:00:00+00:00'];
        yield 'date only is local midnight' => ['2026-03-11', '2026-03-10T11:00:00+00:00'];
        // July 2026: NZST, UTC+12.
        yield 'winter time' => ['2026-07-01T09:00:00', '2026-06-30T21:00:00+00:00'];
        // 5 April 2026, clocks go back from 03:00 to 02:00. 02:30 exists 2 times: take the earlier (NZDT).
        yield 'DST overlap takes earlier instant' => ['2026-04-05T02:30:00', '2026-04-04T13:30:00+00:00'];
        yield 'just after overlap' => ['2026-04-05T03:00:00', '2026-04-04T15:00:00+00:00'];
    }

    #[DataProvider('validValues')]
    public function testParsesLocalTimeToUtc(string $input, string $expectedUtc): void
    {
        $parsed = (new LocalDateTimeParser())->parse($input);

        self::assertSame($expectedUtc, $parsed->format('c'));
        self::assertSame('UTC', $parsed->getTimezone()->getName());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidValues(): iterable
    {
        yield 'Z suffix (D6)' => ['2026-03-11T09:00:00Z'];
        yield 'offset (D6)' => ['2026-03-11T09:00:00+13:00'];
        yield 'impossible day' => ['2026-02-30T09:00:00'];
        yield 'hour 24' => ['2026-03-11T24:00:00'];
        yield 'slash format' => ['11/03/2026'];
        yield 'text' => ['next tuesday'];
        // 27 September 2026, clocks go forward from 02:00 to 03:00. 02:30 does not exist (D7).
        yield 'DST gap' => ['2026-09-27T02:30:00'];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValues(string $input): void
    {
        $this->expectException(InvalidLocalDateTime::class);

        (new LocalDateTimeParser())->parse($input);
    }
}
