<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Unit\Domain;

use EnrolmentSync\Domain\Model\Email;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Normalisation\NameNormaliser;
use EnrolmentSync\Domain\Normalisation\RowNormaliser;
use EnrolmentSync\Domain\Normalisation\TextNormaliser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NormalisationTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'all upper' => ['JOHN', 'John'];
        yield 'all lower' => ['jane', 'Jane'];
        yield 'apostrophe' => ["O'BRIEN", "O'Brien"];
        yield 'hyphen' => ['mary-jane', 'Mary-Jane'];
        yield 'mixed case kept (D4)' => ['McDonald', 'McDonald'];
        yield 'particle kept' => ['van der Berg', 'van der Berg'];
        yield 'already correct' => ["O'Brien", "O'Brien"];
        yield 'macron' => ['ĀPERAHAMA', 'Āperahama'];
    }

    #[DataProvider('names')]
    public function testNameCaseIsFixedOnlyWhenCaseIsLost(string $input, string $expected): void
    {
        self::assertSame($expected, (new NameNormaliser())->normalise($input));
    }

    public function testTextIsTrimmedCollapsedAndComposed(): void
    {
        $decomposed = "  Jose\u{0301}\t \x00 Mari\u{0301}a  "; // e + combining acute accent

        self::assertSame("Jos\u{00E9} Mar\u{00ED}a", (new TextNormaliser())->normalise($decomposed));
    }

    public function testRowNormaliserBuildsTheIdentityKey(): void
    {
        $row = new RawRow(1, [
            'email' => '  User15@Example.COM ', 'first_name' => 'WIREMU', 'last_name' => 'garcia',
            'course_code' => ' eng120 ', 'role' => 'Teacher', 'starts_at' => '2026-03-11T09:00:00',
            'ends_at' => '', 'status' => 'ACTIVE', 'source_updated_at' => '2026-02-11T08:00:00',
        ]);

        $normalised = (new RowNormaliser())->normalise($row);

        self::assertSame('user15@example.com', $normalised->get('email'));
        self::assertSame('Wiremu', $normalised->get('first_name'));
        self::assertSame('Garcia', $normalised->get('last_name'));
        self::assertSame('ENG120', $normalised->get('course_code'));
        self::assertSame('teacher', $normalised->get('role'));
        self::assertSame('active', $normalised->get('status'));
    }

    public function testEmailKeepsDotsAndTags(): void
    {
        self::assertSame('first.last+tag@example.com', Email::fromString('First.Last+Tag@Example.com')->value);
    }

    public function testEmailMaskHidesTheLocalPart(): void
    {
        self::assertSame('j***@example.com', Email::mask('john.smith@example.com'));
    }
}
