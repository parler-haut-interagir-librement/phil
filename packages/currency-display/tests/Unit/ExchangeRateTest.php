<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Phil\CurrencyDisplay\Exception\ConversionOutOfRange;
use Phil\CurrencyDisplay\Exception\InvalidRate;
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExchangeRate::class)]
#[CoversClass(InvalidRate::class)]
#[CoversClass(ConversionOutOfRange::class)]
final class ExchangeRateTest extends TestCase
{
    public function testADecimalRateIsKeptAsItsReducedRatio(): void
    {
        $day = self::day('2026-12-04');
        $rate = ExchangeRate::ofDecimal(self::usd(), self::cad(), '01.33160', $day, 'Bank of Canada');

        self::assertSame([3329, 2500], [$rate->numerator, $rate->denominator]);
        self::assertSame(['USD', 'CAD', $day, 'Bank of Canada'], [$rate->from->code, $rate->to->code, $rate->observedOn, $rate->source]);
        self::assertSame([3, 1], $this->ratio(ExchangeRate::ofDecimal(self::usd(), self::cad(), '3', $day, 'x')));
        self::assertSame([1, 4], $this->ratio(ExchangeRate::ofDecimal(self::usd(), self::cad(), '0.25', $day, 'x')));
    }

    public function testFifteenDigitsOnEitherSideOfThePointAreAccepted(): void
    {
        $day = self::day('2026-12-04');

        self::assertSame([999_999_999_999_999, 1], $this->ratio(ExchangeRate::ofDecimal(self::usd(), self::cad(), '999999999999999', $day, 'x')));
        self::assertSame([1, 1_000_000_000_000_000], $this->ratio(ExchangeRate::ofDecimal(self::usd(), self::cad(), '0.000000000000001', $day, 'x')));
        self::assertSame([3, 2], $this->ratio(ExchangeRate::ofDecimal(self::usd(), self::cad(), '1.500000000000000000000', $day, 'x')));
    }

    /**
     * @return iterable<string, array{Closure(): mixed, string}>
     */
    public static function refusedRates(): iterable
    {
        $day = self::day('2026-12-04');

        yield 'not a decimal' => [static fn (): ExchangeRate => ExchangeRate::ofDecimal(self::usd(), self::cad(), '1,33', $day, 'x'), '"1,33" is not a decimal rate: digits with an optional "." are expected.'];
        yield 'negative' => [static fn (): ExchangeRate => ExchangeRate::ofDecimal(self::usd(), self::cad(), '-1.33', $day, 'x'), '"-1.33" is not a decimal rate: digits with an optional "." are expected.'];
        yield 'a trailing line' => [static fn (): ExchangeRate => ExchangeRate::ofDecimal(self::usd(), self::cad(), "1.33\n", $day, 'x'), "\"1.33\n\" is not a decimal rate: digits with an optional \".\" are expected."];
        yield 'zero' => [static fn (): ExchangeRate => ExchangeRate::ofDecimal(self::usd(), self::cad(), '0.000', $day, 'x'), 'A rate is a positive ratio.'];
        yield 'sixteen digits before' => [static fn (): ExchangeRate => ExchangeRate::ofDecimal(self::usd(), self::cad(), '1000000000000000', $day, 'x'), '"1000000000000000" counts more than 15 digits before or after the point.'];
        yield 'sixteen digits after' => [static fn (): ExchangeRate => ExchangeRate::ofDecimal(self::usd(), self::cad(), '0.0000000000000001', $day, 'x'), '"0.0000000000000001" counts more than 15 digits before or after the point.'];
        yield 'zero numerator' => [static fn (): ExchangeRate => ExchangeRate::ofRatio(self::usd(), self::cad(), 0, 1, $day, 'x'), 'A rate is a positive ratio.'];
        yield 'zero denominator' => [static fn (): ExchangeRate => ExchangeRate::ofRatio(self::usd(), self::cad(), 1, 0, $day, 'x'), 'A rate is a positive ratio.'];
        yield 'negative denominator' => [static fn (): ExchangeRate => ExchangeRate::ofRatio(self::usd(), self::cad(), -1, -1, $day, 'x'), 'A rate is a positive ratio.'];
        yield 'a currency to itself' => [static fn (): ExchangeRate => ExchangeRate::ofRatio(self::cad(), self::cad(), 2, 1, $day, 'x'), 'A rate from CAD to CAD is 1.'];
    }

    /**
     * @param Closure(): mixed $create
     */
    #[DataProvider('refusedRates')]
    public function testARateThatCannotBeOneIsRefused(Closure $create, string $message): void
    {
        $this->expectException(InvalidRate::class);
        $this->expectExceptionMessageIs($message);

        $create();
    }

    public function testACurrencyToItselfIsOneInAnyRatio(): void
    {
        self::assertSame([1, 1], $this->ratio(ExchangeRate::ofRatio(self::cad(), self::cad(), 7, 7, self::day('2026-12-04'), 'x')));
    }

    public function testTheInverseIsExact(): void
    {
        $rate = ExchangeRate::ofDecimal(self::usd(), self::cad(), '1.3316', self::day('2026-12-04'), 'Bank of Canada');
        $inverse = $rate->inverse();

        self::assertSame(['CAD', 'USD', 2500, 3329], [$inverse->from->code, $inverse->to->code, $inverse->numerator, $inverse->denominator]);
        self::assertSame([$rate->observedOn, 'Bank of Canada'], [$inverse->observedOn, $inverse->source]);
        self::assertSame([3329, 2500], $this->ratio($inverse->inverse()));
    }

    public function testAChainCrossesThroughTheMiddleCurrencyExactly(): void
    {
        $euroRate = ExchangeRate::ofDecimal($this->eur(), self::cad(), '1.4612', self::day('2026-12-03'), 'Bank of Canada');
        $dollarRate = ExchangeRate::ofDecimal(self::usd(), self::cad(), '1.3316', self::day('2026-12-04'), 'Bank of Canada');

        $chain = $euroRate->then($dollarRate->inverse());

        self::assertSame(['EUR', 'USD', 3653, 3329], [$chain->from->code, $chain->to->code, $chain->numerator, $chain->denominator]);
        self::assertEquals(self::day('2026-12-03'), $chain->observedOn);
        self::assertSame('Bank of Canada', $chain->source);
        self::assertEquals(self::day('2026-12-03'), $dollarRate->then($euroRate->inverse())->observedOn);
    }

    public function testAChainOfTwoSourcesNamesBoth(): void
    {
        $first = ExchangeRate::ofDecimal(self::usd(), self::cad(), '1.25', self::day('2026-12-04'), 'Bank of Canada');
        $second = ExchangeRate::ofDecimal(self::cad(), $this->eur(), '0.8', self::day('2026-12-04'), 'European Central Bank');

        $chain = $first->then($second);

        self::assertSame('Bank of Canada + European Central Bank', $chain->source);
        self::assertSame([1, 1], $this->ratio($chain));
    }

    public function testAChainIsReducedCrosswiseBeforeItMultiplies(): void
    {
        $day = self::day('2026-12-04');
        $first = ExchangeRate::ofRatio(self::usd(), self::cad(), 4_000_000_007, 4_000_000_009, $day, 'x');
        $second = ExchangeRate::ofRatio(self::cad(), $this->eur(), 4_000_000_009, 4_000_000_007, $day, 'x');
        $third = ExchangeRate::ofRatio(self::cad(), $this->eur(), 12_000_000_027, 1, $day, 'x');
        $fourth = ExchangeRate::ofRatio(self::cad(), $this->eur(), 1, 12_000_000_021, $day, 'x');

        self::assertSame([1, 1], $this->ratio($first->then($second)));
        self::assertSame([12_000_000_021, 1], $this->ratio($first->then($third)));
        self::assertSame([1, 12_000_000_027], $this->ratio($first->then($fourth)));
    }

    public function testAChainMustStartWhereTheRateEnds(): void
    {
        $rate = ExchangeRate::ofDecimal(self::usd(), self::cad(), '1.3316', self::day('2026-12-04'), 'x');

        $this->expectException(InvalidRate::class);
        $this->expectExceptionMessageIs('The rate applies to CAD, not to USD.');

        $rate->then($rate);
    }

    public function testAChainWhoseRatioLeavesTheNativeIntegerIsRefused(): void
    {
        $day = self::day('2026-12-04');
        $rate = ExchangeRate::ofRatio(self::usd(), self::cad(), 4_000_000_000, 1, $day, 'x');

        $this->expectException(ConversionOutOfRange::class);
        $this->expectExceptionMessageIs('The conversion leaves the range of a native integer.');

        $rate->then(ExchangeRate::ofRatio(self::cad(), $this->eur(), 3_000_000_000, 1, $day, 'x'));
    }

    public function testAChainWhoseDenominatorLeavesTheNativeIntegerIsRefused(): void
    {
        $day = self::day('2026-12-04');
        $rate = ExchangeRate::ofRatio(self::usd(), self::cad(), 1, 4_000_000_000, $day, 'x');

        $this->expectException(ConversionOutOfRange::class);

        $rate->then(ExchangeRate::ofRatio(self::cad(), $this->eur(), 1, 3_000_000_000, $day, 'x'));
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function conversions(): iterable
    {
        yield 'rounded down' => ['CAD', 'USD', '0.7510', '19.99', '15.01'];
        yield 'half rounded up' => ['CAD', 'USD', '0.5', '0.25', '0.13'];
        yield 'just under half rounded down' => ['CAD', 'USD', '0.4999', '0.25', '0.12'];
        yield 'negative half rounded away from zero' => ['CAD', 'USD', '0.5', '-0.25', '-0.13'];
        yield 'negative just under half rounded toward zero' => ['CAD', 'USD', '0.4999', '-0.25', '-0.12'];
        yield 'one unit, half rounded up' => ['CAD', 'USD', '0.5', '0.01', '0.01'];
        yield 'minus one unit, half rounded away from zero' => ['CAD', 'USD', '0.5', '-0.01', '-0.01'];
        yield 'exact' => ['CAD', 'USD', '2', '1.50', '3.00'];
        yield 'to fewer decimals' => ['CAD', 'JPY', '109.6131', '19.99', '2191'];
        yield 'from fewer decimals' => ['JPY', 'CAD', '0.009123', '2191', '19.99'];
        yield 'to more decimals' => ['CAD', 'BHD', '0.2768', '10', '2.768'];
        yield 'zero' => ['CAD', 'USD', '0.7510', '0', '0.00'];
    }

    #[DataProvider('conversions')]
    public function testAnAmountIsConvertedAndRoundedOnceToTheTargetPrecision(string $from, string $to, string $rate, string $amount, string $converted): void
    {
        $exchange = ExchangeRate::ofDecimal(Currency::of($from), Currency::of($to), $rate, self::day('2026-12-04'), 'x');
        $result = $exchange->convert(Money::ofDecimal($amount, Currency::of($from)));

        self::assertSame([$to, $converted], [$result->currency->code, $result->toDecimal()]);
    }

    public function testAnAmountOfAnotherCurrencyIsRefused(): void
    {
        $rate = ExchangeRate::ofDecimal(self::usd(), self::cad(), '1.3316', self::day('2026-12-04'), 'x');

        $this->expectException(InvalidRate::class);
        $this->expectExceptionMessageIs('The rate applies to USD, not to CAD.');

        $rate->convert(Money::of(100, self::cad()));
    }

    public function testAConversionThatLeavesTheNativeIntegerIsRefused(): void
    {
        $rate = ExchangeRate::ofDecimal(self::cad(), self::usd(), '3', self::day('2026-12-04'), 'x');

        $this->expectException(ConversionOutOfRange::class);

        $rate->convert(Money::of(\PHP_INT_MAX, self::cad()));
    }

    public function testAConversionToMoreDecimalsThatLeavesTheNativeIntegerIsRefused(): void
    {
        $rate = ExchangeRate::ofDecimal(self::cad(), $this->bhd(), '1', self::day('2026-12-04'), 'x');

        $this->expectException(ConversionOutOfRange::class);

        $rate->convert(Money::of(intdiv(\PHP_INT_MAX, 2), self::cad()));
    }

    public function testAConversionToFewerDecimalsThatLeavesTheNativeIntegerIsRefused(): void
    {
        $rate = ExchangeRate::ofRatio(self::cad(), Currency::of('JPY'), 1, intdiv(\PHP_INT_MAX, 50), self::day('2026-12-04'), 'x');

        $this->expectException(ConversionOutOfRange::class);

        $rate->convert(Money::of(1, self::cad()));
    }

    public function testTheRateIsWrittenAsADecimalToTheDigitsAsked(): void
    {
        $rate = ExchangeRate::ofDecimal(self::usd(), self::cad(), '1.3316', self::day('2026-12-04'), 'x');

        self::assertSame('1.3316', $rate->toDecimal(4));
        self::assertSame('1.33', $rate->toDecimal(2));
        self::assertSame('1', $rate->toDecimal(0));
        self::assertSame('0.7510', $rate->inverse()->toDecimal(4));
        self::assertSame('0.0091', ExchangeRate::ofDecimal(self::usd(), self::cad(), '0.009123', self::day('2026-12-04'), 'x')->toDecimal(4));
        self::assertSame('0.009', ExchangeRate::ofDecimal(self::usd(), self::cad(), '0.0085', self::day('2026-12-04'), 'x')->toDecimal(3));
    }

    /**
     * @return array{int, int}
     */
    private function ratio(ExchangeRate $rate): array
    {
        return [$rate->numerator, $rate->denominator];
    }

    private static function day(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day, new DateTimeZone('UTC'));
    }

    private static function cad(): Currency
    {
        return Currency::of('CAD');
    }

    private static function usd(): Currency
    {
        return Currency::of('USD');
    }

    private function eur(): Currency
    {
        return Currency::of('EUR');
    }

    private function bhd(): Currency
    {
        return Currency::of('BHD');
    }
}
