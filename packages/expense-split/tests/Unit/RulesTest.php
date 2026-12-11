<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Internal\Rules;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rules::class)]
final class RulesTest extends TestCase
{
    public function testAnIdIsKeptAsGiven(): void
    {
        self::assertSame('0f8e-A_b', Rules::id('0f8e-A_b', 'a member'));
        self::assertSame(str_repeat('a', 64), Rules::id(str_repeat('a', 64), 'a member'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badIds(): iterable
    {
        yield 'empty' => [''];
        yield 'leading dash' => ['-a'];
        yield 'leading underscore' => ['_a'];
        yield 'space' => ['a b'];
        yield 'dot' => ['a.b'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'new line after' => ["a\n"];
        yield 'new line before' => ["\na"];
    }

    #[DataProvider('badIds')]
    public function testAnIdBreakingTheRuleIsRefused(string $id): void
    {
        $this->expectExceptionObject(InvalidGroup::because(\sprintf('the id of a member, "%s", is not 1 to 64 letters, digits, "-" or "_"', $id)));

        Rules::id($id, 'a member');
    }

    public function testATextIsNormalized(): void
    {
        self::assertSame('Gas and tolls', Rules::text("  Gas\n and\t tolls ", 'a title', 13));
        self::assertSame('ééé', Rules::text('ééé', 'a title', 3));
        // U+0100 is written C4 80: read as bytes, its second byte would pass for a control character.
        self::assertSame('Ā', Rules::text('Ā', 'a title', 3));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badTexts(): iterable
    {
        yield 'not UTF-8' => ["\xFF", 'a title is not UTF-8'];
        yield 'control character' => ["a\u{7F}b", 'a title holds a control character'];
        yield 'empty' => [" \n ", 'a title is empty'];
        yield 'too long' => ['éééé', 'a title is longer than 3 characters'];
    }

    #[DataProvider('badTexts')]
    public function testATextBreakingTheRuleIsRefused(string $text, string $reason): void
    {
        $this->expectExceptionObject(InvalidGroup::because($reason));

        Rules::text($text, 'a title', 3);
    }

    public function testAnAmountAboveZeroUpToTheMaximumIsKept(): void
    {
        $cad = Currency::of('CAD');

        self::assertSame(1, Rules::amount(Money::of(1, $cad), 'an amount')->minorUnits);
        self::assertSame(Rules::MAX_MINOR_UNITS, Rules::amount(Money::of(Rules::MAX_MINOR_UNITS, $cad), 'an amount')->minorUnits);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function badAmounts(): iterable
    {
        yield 'zero' => [0, '0.00'];
        yield 'negative' => [-1, '-0.01'];
        yield 'too large' => [Rules::MAX_MINOR_UNITS + 1, '10000000000.01'];
    }

    #[DataProvider('badAmounts')]
    public function testAnAmountOutsideTheRangeIsRefused(int $units, string $decimal): void
    {
        $this->expectExceptionObject(InvalidGroup::because(\sprintf('an amount, %s CAD, is not above zero and at most 1000000000000 units', $decimal)));

        Rules::amount(Money::of($units, Currency::of('CAD')), 'an amount');
    }

    public function testAMomentIsKeptInUtcToTheSecond(): void
    {
        $moment = Rules::moment(new DateTimeImmutable('2026-12-11 22:30:15.75', new DateTimeZone('America/Toronto')));

        self::assertSame('2026-12-12T03:30:15.000000+00:00', $moment->format('Y-m-d\TH:i:s.uP'));
    }

    public function testADayIsTheOneWhereTheMomentWasGiven(): void
    {
        $day = Rules::day(new DateTimeImmutable('2026-12-11 22:30:15', new DateTimeZone('America/Toronto')));

        self::assertSame('2026-12-11T00:00:00.000000+00:00', $day->format('Y-m-d\TH:i:s.uP'));
    }
}
