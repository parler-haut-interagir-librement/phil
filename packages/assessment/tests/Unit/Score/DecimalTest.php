<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Score;

use Phil\Assessment\Exception\InvalidDecimal;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Score\Fraction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Decimal::class)]
#[CoversClass(InvalidDecimal::class)]
final class DecimalTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function texts(): iterable
    {
        yield 'whole' => ['2', '2', 2_000_000];
        yield 'signed' => ['+2.5', '2.5', 2_500_000];
        yield 'negative' => ['-0.25', '-0.25', -250_000];
        yield 'trailing zeros' => ['1.500000', '1.5', 1_500_000];
        yield 'millionth' => ['0.000001', '0.000001', 1];
        yield 'largest' => ['999999999.999999', '999999999.999999', 999_999_999_999_999];
        yield 'zero' => ['-0', '0', 0];
    }

    #[DataProvider('texts')]
    public function testItReadsAndWritesItsShortestText(string $text, string $written, int $millionths): void
    {
        $decimal = Decimal::of($text);

        self::assertSame($millionths, $decimal->millionths);
        self::assertSame($written, $decimal->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'float notation' => ['1e3'];
        yield 'comma' => ['1,5'];
        yield 'too many places' => ['0.1234567'];
        yield 'too many digits' => ['1000000000'];
        yield 'point alone' => ['1.'];
        yield 'leading point' => ['.5'];
        yield 'text after' => ["1\n"];
        yield 'space' => [' 1'];
    }

    #[DataProvider('refused')]
    public function testItRefusesWhatIsNotADecimal(string $text): void
    {
        $this->expectException(InvalidDecimal::class);
        $this->expectExceptionMessageIsOrContains('is not a decimal of at most 9 digits before the point and 6 after it.');

        Decimal::of($text);
    }

    public function testTheRefusalCutsALongText(): void
    {
        try {
            Decimal::of(str_repeat('9', 60));
            self::fail('A long text is not a decimal.');
        } catch (InvalidDecimal $invalidDecimal) {
            self::assertSame('"'.str_repeat('9', 40).'" is not a decimal of at most 9 digits before the point and 6 after it.', $invalidDecimal->getMessage());
        }

        try {
            Decimal::of('x'.str_repeat('é', 60));
            self::fail('Letters are not a decimal.');
        } catch (InvalidDecimal $invalidDecimal) {
            self::assertSame('"x'.str_repeat('é', 39).'" is not a decimal of at most 9 digits before the point and 6 after it.', $invalidDecimal->getMessage());
        }
    }

    public function testItAddsAndSubtracts(): void
    {
        self::assertSame('3.75', Decimal::of('1.5')->plus(Decimal::of('2.25'))->toString());
        self::assertSame('-0.75', Decimal::of('1.5')->minus(Decimal::of('2.25'))->toString());
        self::assertSame('0', Decimal::zero()->toString());
        self::assertSame('-7', Decimal::fromInt(-7)->toString());
    }

    public function testFromIntKeepsTheBounds(): void
    {
        self::assertSame('999999999', Decimal::fromInt(999_999_999)->toString());
        self::assertSame('-999999999', Decimal::fromInt(-999_999_999)->toString());

        $this->expectException(InvalidDecimal::class);
        $this->expectExceptionMessageIsOrContains('The result of the operation leaves the range of the decimals.');

        Decimal::fromInt(1_000_000_000);
    }

    public function testFromIntRefusesTheNegativeBeyondTheBounds(): void
    {
        $this->expectException(InvalidDecimal::class);

        Decimal::fromInt(-1_000_000_000);
    }

    public function testAProductByAShareRoundsHalfAwayFromZero(): void
    {
        self::assertSame('0.666667', Decimal::fromInt(1)->times(Fraction::of(2, 3))->toString());
        self::assertSame('0.333333', Decimal::fromInt(1)->times(Fraction::of(1, 3))->toString());
        self::assertSame('-0.666667', Decimal::fromInt(-1)->times(Fraction::of(2, 3))->toString());
        self::assertSame('0.000001', Decimal::of('0.000001')->times(Fraction::of(1, 2))->toString());
        self::assertSame('-0.000001', Decimal::of('-0.000001')->times(Fraction::of(1, 2))->toString());
        self::assertSame('0', Decimal::of('0.000001')->times(Fraction::of(1, 3))->toString());
        self::assertSame('3', Decimal::fromInt(3)->times(Fraction::one())->toString());
    }

    public function testAProductByARatioThatMayBeNegative(): void
    {
        self::assertSame('-1.333333', Decimal::fromInt(2)->timesRatio(-2, 3)->toString());
        self::assertSame('1.333333', Decimal::fromInt(2)->timesRatio(2, 3)->toString());
        self::assertSame('2', Decimal::fromInt(2)->timesRatio(1, 1)->toString());

        $this->expectException(InvalidDecimal::class);

        Decimal::fromInt(2)->timesRatio(1, 0);
    }

    public function testItMultipliesByAWholeNumberAndByADecimal(): void
    {
        self::assertSame('-12', Decimal::fromInt(2)->timesInt(-6)->toString());
        self::assertSame('0.5', Decimal::fromInt(2)->timesDecimal(Decimal::of('0.25'))->toString());
        self::assertSame('0.000002', Decimal::of('0.000003')->timesDecimal(Decimal::of('0.5'))->toString());
        self::assertSame('0', Decimal::fromInt(5)->timesInt(0)->toString());
    }

    public function testAProductOutOfRangeIsRefused(): void
    {
        $this->expectException(InvalidDecimal::class);
        $this->expectExceptionMessageIsOrContains('The result of the operation leaves the range of the decimals.');

        Decimal::of('999999999')->timesInt(10_000);
    }

    public function testANegativeProductOutOfRangeIsRefused(): void
    {
        $this->expectException(InvalidDecimal::class);

        Decimal::of('-999999999')->timesInt(-10_000);
    }

    public function testASumOutOfRangeIsRefused(): void
    {
        $large = Decimal::of('999999999')->timesInt(9000);

        $this->expectException(InvalidDecimal::class);

        $large->plus($large);
    }

    public function testADifferenceOutOfRangeIsRefused(): void
    {
        $large = Decimal::of('999999999')->timesInt(9000);

        $this->expectException(InvalidDecimal::class);

        $large->timesInt(-1)->minus($large);
    }

    public function testItDividesByAWholeNumber(): void
    {
        self::assertSame('0.333333', Decimal::fromInt(1)->dividedBy(3)->toString());
        self::assertSame('0.666667', Decimal::fromInt(2)->dividedBy(3)->toString());
        self::assertSame('-0.666667', Decimal::fromInt(2)->dividedBy(-3)->toString());
        self::assertSame('-0.666667', Decimal::fromInt(-2)->dividedBy(3)->toString());
        self::assertSame('0.666667', Decimal::fromInt(-2)->dividedBy(-3)->toString());
        self::assertSame('-2', Decimal::fromInt(2)->dividedBy(-1)->toString());
        self::assertSame('2', Decimal::fromInt(2)->dividedBy(1)->toString());

        $this->expectException(InvalidDecimal::class);
        $this->expectExceptionMessageIsOrContains('A decimal cannot be divided by zero.');

        Decimal::fromInt(1)->dividedBy(0);
    }

    public function testTheRatioOfTwoDecimals(): void
    {
        self::assertSame('0.5', Decimal::fromInt(1)->ratio(Decimal::fromInt(2))->toString());
        self::assertSame('-0.5', Decimal::fromInt(-1)->ratio(Decimal::fromInt(2))->toString());
        self::assertSame('-0.5', Decimal::fromInt(1)->ratio(Decimal::fromInt(-2))->toString());
        self::assertSame('0.5', Decimal::fromInt(-1)->ratio(Decimal::fromInt(-2))->toString());
        self::assertSame('0.666667', Decimal::fromInt(2)->ratio(Decimal::fromInt(3))->toString());
        self::assertSame('0', Decimal::zero()->ratio(Decimal::fromInt(-3))->toString());
        // The largest number of millionths whose product by a million stays a whole number of PHP.
        self::assertSame('9223372.036854', Decimal::of('9223372.036854')->ratio(Decimal::fromInt(1))->toString());
        self::assertSame('-0.000001', Decimal::of('-0.000001')->ratio(Decimal::of('0.999999'))->toString());
        self::assertSame('0.000001', Decimal::of('0.000001')->ratio(Decimal::of('0.999999'))->toString());
        self::assertSame('-1', Decimal::of('0.000001')->ratio(Decimal::of('-0.000001'))->toString());
        self::assertSame('1', Decimal::of('0.000001')->ratio(Decimal::of('0.000001'))->toString());

        $this->expectException(InvalidDecimal::class);

        Decimal::fromInt(1)->ratio(Decimal::zero());
    }

    public function testItRoundsToPlaces(): void
    {
        self::assertSame('0.6667', Decimal::of('0.666666')->round(4)->toString());
        self::assertSame('-0.6667', Decimal::of('-0.666666')->round(4)->toString());
        self::assertSame('0.1235', Decimal::of('0.12345')->round(4)->toString());
        self::assertSame('0.1234', Decimal::of('0.123449')->round(4)->toString());
        self::assertSame('3', Decimal::of('2.5')->round(0)->toString());
        self::assertSame('2.5', Decimal::of('2.5')->round(6)->toString());
        self::assertSame('0.000001', Decimal::of('0.000001')->round(6)->toString());
        self::assertSame('-0.000001', Decimal::of('-0.000001')->round(6)->toString());
    }

    public function testRoundingRefusesPlacesOutOfRange(): void
    {
        try {
            Decimal::fromInt(1)->round(-1);
            self::fail('Negative places are refused.');
        } catch (InvalidDecimal $invalidDecimal) {
            self::assertSame('A decimal is rounded to 0 to 6 places, not -1.', $invalidDecimal->getMessage());
        }

        $this->expectException(InvalidDecimal::class);
        $this->expectExceptionMessageIsOrContains('not 7.');

        Decimal::fromInt(1)->round(7);
    }

    public function testItComparesExactly(): void
    {
        $one = Decimal::of('1');
        $more = Decimal::of('1.000001');

        self::assertSame(-1, $one->compare($more));
        self::assertSame(1, $more->compare($one));
        self::assertSame(0, $one->compare(Decimal::of('1.0')));
        self::assertTrue($more->isGreaterThan($one));
        self::assertFalse($one->isGreaterThan($one));
        self::assertTrue($one->isLessThan($more));
        self::assertFalse($one->isLessThan($one));
        self::assertTrue($one->equals(Decimal::of('1.000')));
        self::assertFalse($one->equals($more));
        self::assertSame($more, $one->max($more));
        self::assertSame($more, $more->max($one));
        self::assertSame($one, $one->max(Decimal::of('1')));
    }

    public function testItSaysItsSign(): void
    {
        self::assertTrue(Decimal::zero()->isZero());
        self::assertFalse(Decimal::of('0.000001')->isZero());
        self::assertTrue(Decimal::of('-0.000001')->isNegative());
        self::assertFalse(Decimal::zero()->isNegative());
        self::assertSame('0.5', Decimal::of('-0.5')->abs()->toString());
    }

    public function testAShareBecomesADecimal(): void
    {
        self::assertSame('0.666667', Decimal::fromFraction(Fraction::of(2, 3))->toString());
        self::assertSame('1', Decimal::fromFraction(Fraction::one())->toString());
    }
}
