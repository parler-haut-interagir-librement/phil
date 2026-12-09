<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Domain;

use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(CodeFormat::class)]
final class CodeFormatTest extends TestCase
{
    public function testTheDefaultsLeaveOutTheCharactersAPersonConfuses(): void
    {
        $format = new CodeFormat();

        self::assertSame('', $format->prefix);
        self::assertSame(8, $format->length);
        self::assertSame('ACDEFGHJKMNPQRTUVWXY34679', $format->alphabet);
        self::assertSame(25 ** 8, $format->capacity());
        self::assertSame(intdiv(25 ** 8, 100), $format->batchLimit());

        foreach (str_split('0O1IL2Z5S8B') as $confused) {
            self::assertStringNotContainsString($confused, CodeFormat::DICTATION_ALPHABET);
        }
    }

    public function testACodeIsDrawnFromTheAlphabetAfterThePrefix(): void
    {
        $format = new CodeFormat('GALA', 6, 'AB');
        $randomizer = new Randomizer(new Mt19937(42));

        for ($draw = 0; $draw < 20; ++$draw) {
            self::assertMatchesRegularExpression('/^GALA[AB]{6}$/D', $format->generate($randomizer)->value);
        }
    }

    public function testTheCapacityOfASmallFormat(): void
    {
        self::assertSame(16, new CodeFormat('', 4, 'AB')->capacity());
        self::assertSame(0, new CodeFormat('', 4, 'AB')->batchLimit());
        self::assertSame(81, new CodeFormat('', 4, 'ABC')->capacity());
        self::assertSame(36 ** 12, new CodeFormat('', 12, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789')->capacity());
    }

    public function testTheCapacityStopsAtTheLargestInteger(): void
    {
        self::assertSame(\PHP_INT_MAX, new CodeFormat('', 13, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789')->capacity());
        self::assertSame(\PHP_INT_MAX, new CodeFormat('', 32, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789')->capacity());
        self::assertSame(2 ** 32, new CodeFormat('', 32, 'AB')->capacity());
    }

    #[TestWith(['ABCDEFGHIJKLMNOP', 16])]
    #[TestWith(['AB', 30])]
    #[TestWith(['', 4])]
    #[TestWith(['', 32])]
    public function testTheLimitsOfAFormat(string $prefix, int $length): void
    {
        self::assertSame($length, new CodeFormat($prefix, $length)->length);
    }

    #[TestWith(['abc', 8, 'The prefix "abc" holds up to 16 uppercase letters and digits.'])]
    #[TestWith(['ABCDEFGHIJKLMNOPQ', 8, 'The prefix "ABCDEFGHIJKLMNOPQ" holds up to 16 uppercase letters and digits.'])]
    #[TestWith(['A-B', 8, 'The prefix "A-B" holds up to 16 uppercase letters and digits.'])]
    #[TestWith(['', 3, 'A code holds 4 random characters or more, and 32 characters in all; 3 after "" does not fit.'])]
    #[TestWith(['', 33, 'A code holds 4 random characters or more, and 32 characters in all; 33 after "" does not fit.'])]
    #[TestWith(['ABCDEFGHIJKLMNOP', 17, 'A code holds 4 random characters or more, and 32 characters in all; 17 after "ABCDEFGHIJKLMNOP" does not fit.'])]
    public function testAFormatThatCannotBeIsRefused(string $prefix, int $length, string $reason): void
    {
        $this->expectExceptionObject(InvalidCoupon::because($reason));

        new CodeFormat($prefix, $length);
    }

    public function testTheRefusedPrefixIsQuotedShortAndValid(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The prefix "'.str_repeat('a', 32).'" holds up to 16 uppercase letters and digits.'));

        new CodeFormat(str_repeat('a', 40));
    }

    public function testTheRefusedPrefixCountsCharactersNotBytes(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The prefix "'.str_repeat('é', 32).'" holds up to 16 uppercase letters and digits.'));

        new CodeFormat(str_repeat('é', 40));
    }

    public function testAPrefixEndingWithANewlineIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because("The prefix \"ABC\n\" holds up to 16 uppercase letters and digits."));

        new CodeFormat("ABC\n");
    }

    public function testTheRefusedPrefixNeverQuotesBrokenUtf8(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The prefix "?" holds up to 16 uppercase letters and digits.'));

        new CodeFormat("\xC3");
    }

    #[TestWith([''])]
    #[TestWith(['A'])]
    #[TestWith(['AA'])]
    #[TestWith(['ABA'])]
    #[TestWith(['ab'])]
    #[TestWith(['A-'])]
    #[TestWith(['AB-'])]
    #[TestWith(['-AB'])]
    #[TestWith(["AB\n"])]
    #[TestWith(['ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789A'])]
    public function testAnAlphabetThatCannotBeIsRefused(string $alphabet): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The alphabet holds 2 distinct uppercase letters or digits or more, each once.'));

        new CodeFormat('', 8, $alphabet);
    }
}
