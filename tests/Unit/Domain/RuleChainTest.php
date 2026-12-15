<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit\Domain;

use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Model\EnrolmentRecord;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Normalisation\LocalDateTimeParser;
use EnrolmentSync\Domain\Normalisation\RowNormaliser;
use EnrolmentSync\Domain\Validation\RecordFactory;
use EnrolmentSync\Domain\Validation\RuleChain;
use EnrolmentSync\Domain\Validation\RuleViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleChainTest extends TestCase
{
    /** @param array<string, string> $overrides */
    private static function build(array $overrides): EnrolmentRecord|RuleViolation
    {
        $fields = array_merge([
            'email' => 'user1@example.com', 'first_name' => 'Linh', 'last_name' => 'Nakamura',
            'course_code' => 'PHY210', 'role' => 'student', 'starts_at' => '2026-03-11T09:00:00',
            'ends_at' => '2026-11-11T17:00:00', 'status' => 'active', 'source_updated_at' => '2026-02-11T08:00:00',
        ], $overrides);
        $parser = new LocalDateTimeParser();
        $row = (new RowNormaliser())->normalise(new RawRow(7, $fields));

        return (new RecordFactory(RuleChain::standard($parser), $parser))->build($row);
    }

    public function testValidRowBecomesARecord(): void
    {
        $record = self::build([]);

        self::assertInstanceOf(EnrolmentRecord::class, $record);
        self::assertSame(7, $record->line);
        self::assertSame('2026-03-10T20:00:00+00:00', $record->startsAt->format('c'));
    }

    public function testEmptyEndsAtIsAllowed(): void
    {
        $record = self::build(['ends_at' => '']);

        self::assertInstanceOf(EnrolmentRecord::class, $record);
        self::assertNull($record->endsAt);
    }

    public function testEndsAtEqualToStartsAtIsValid(): void
    {
        self::assertInstanceOf(EnrolmentRecord::class, self::build(['ends_at' => '2026-03-11T09:00:00']));
    }

    /** @return iterable<string, array{array<string, string>, ReasonCode}> */
    public static function invalidRows(): iterable
    {
        yield 'empty last name' => [['last_name' => ''], ReasonCode::MissingField];
        yield 'white space only' => [['first_name' => "  \t "], ReasonCode::MissingField];
        yield 'unknown role (D10)' => [['role' => 'lecturer'], ReasonCode::MissingField];
        yield 'unknown status (D10)' => [['status' => 'deleted'], ReasonCode::MissingField];
        yield 'over-long name (D11)' => [['first_name' => str_repeat('a', 256)], ReasonCode::MissingField];
        yield 'double at sign' => [['email' => 'john@example.com@example.com'], ReasonCode::InvalidEmail];
        yield 'no domain' => [['email' => 'john@'], ReasonCode::InvalidEmail];
        yield 'over-long email (D11)' => [['email' => str_repeat('a', 250) . '@example.com'], ReasonCode::InvalidEmail];
        yield 'bad start date' => [['starts_at' => '2026-13-01'], ReasonCode::BadDate];
        yield 'bad optional end date' => [['ends_at' => 'soon'], ReasonCode::BadDate];
        yield 'bad source date' => [['source_updated_at' => '2026-03-11T09:00:00Z'], ReasonCode::BadDate];
        yield 'ends before start' => [['ends_at' => '2026-03-11T08:59:59'], ReasonCode::EndsBeforeStart];
        yield 'first failing rule wins' => [['last_name' => '', 'email' => 'bad'], ReasonCode::MissingField];
        yield 'email before dates' => [['email' => 'bad', 'starts_at' => 'bad'], ReasonCode::InvalidEmail];
    }

    /** @param array<string, string> $overrides */
    #[DataProvider('invalidRows')]
    public function testInvalidRowGivesTheFirstFailingReason(array $overrides, ReasonCode $expected): void
    {
        $result = self::build($overrides);

        self::assertInstanceOf(RuleViolation::class, $result);
        self::assertSame($expected, $result->reason);
        self::assertNotSame('', $result->detail);
    }
}
