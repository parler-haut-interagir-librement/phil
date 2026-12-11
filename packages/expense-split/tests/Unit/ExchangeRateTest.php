<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\ExchangeRate;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExchangeRate::class)]
final class ExchangeRateTest extends TestCase
{
    public function testARateKeepsItsCurrenciesAndText(): void
    {
        $rate = ExchangeRate::of(Currency::of('USD'), Currency::of('CAD'), '1.3725');

        self::assertSame(['USD', 'CAD', '1.3725'], [$rate->from->code, $rate->to->code, $rate->rate]);
    }

    /**
     * @return iterable<string, array{string, string, string, int, int}>
     */
    public static function conversions(): iterable
    {
        yield 'half rounds up' => ['USD', 'CAD', '1.3725', 5000, 6863];
        yield 'below half rounds down' => ['USD', 'CAD', '1.3724', 5000, 6862];
        yield 'whole rate' => ['USD', 'CAD', '2', 150, 300];
        yield 'to a currency without decimals' => ['CAD', 'JPY', '110.25', 1001, 1104];
        yield 'from a currency without decimals' => ['JPY', 'CAD', '0.0091', 1000, 910];
        yield 'to a currency with three decimals' => ['CAD', 'KWD', '0.2251', 10_000, 22_510];
        yield 'eight decimals' => ['USD', 'CAD', '0.00000001', 1_000_000_000_000, 10_000];
        yield 'six digits' => ['CAD', 'JPY', '999999', 100, 999_999];
    }

    #[DataProvider('conversions')]
    public function testAConversionRoundsHalfAwayFromZero(string $from, string $to, string $rate, int $units, int $converted): void
    {
        $amount = ExchangeRate::of(Currency::of($from), Currency::of($to), $rate)->convert(Money::of($units, Currency::of($from)));

        self::assertSame([$converted, $to], [$amount->minorUnits, $amount->currency->code]);
    }

    public function testAConversionAtHalfAUnitRoundsUp(): void
    {
        self::assertSame(1, ExchangeRate::of(Currency::of('USD'), Currency::of('CAD'), '0.005')->convert(Money::of(100, Currency::of('USD')))->minorUnits);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badRates(): iterable
    {
        yield 'zero' => ['0'];
        yield 'zero with decimals' => ['0.000'];
        yield 'zeros' => ['00'];
        yield 'leading zero' => ['01.5'];
        yield 'negative' => ['-1.2'];
        yield 'seven digits' => ['1000000'];
        yield 'nine decimals' => ['1.000000001'];
        yield 'point alone' => ['1.'];
        yield 'no whole part' => ['.5'];
        yield 'exponent' => ['1e3'];
        yield 'new line' => ["1.2\n"];
        yield 'space' => [' 1.2'];
    }

    #[DataProvider('badRates')]
    public function testARateThatIsNotSuchANumberIsRefused(string $rate): void
    {
        $this->expectExceptionObject(InvalidGroup::because(\sprintf('the rate "%s" is not a number above zero, with six digits before the point and eight after at most', $rate)));

        ExchangeRate::of(Currency::of('USD'), Currency::of('CAD'), $rate);
    }

    public function testARateBetweenOneCurrencyAndItselfIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('a rate converts between two currencies, not from CAD to itself'));

        ExchangeRate::of(Currency::of('CAD'), Currency::of('CAD'), '1');
    }

    public function testAnAmountThatConvertsToNothingIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('1.00 USD converted, 0.00 CAD, is not above zero and at most 1000000000000 units'));

        ExchangeRate::of(Currency::of('USD'), Currency::of('CAD'), '0.0049')->convert(Money::of(100, Currency::of('USD')));
    }

    public function testAnAmountInAnotherCurrencyIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the rate converts from USD, not from EUR'));

        ExchangeRate::of(Currency::of('USD'), Currency::of('CAD'), '1.3725')->convert(Money::of(100, Currency::of('EUR')));
    }

    public function testTheLargestAmountAtTheLargestRateIsConverted(): void
    {
        $rate = ExchangeRate::of(Currency::of('USD'), Currency::of('CAD'), '999999.99999999');

        self::assertSame(922_000_000, $rate->convert(Money::of(922, Currency::of('USD')))->minorUnits);

        $this->expectExceptionObject(InvalidGroup::because('9.23 USD is too large to convert'));

        $rate->convert(Money::of(923, Currency::of('USD')));
    }

    public function testAConversionAboveTheMaximumIsRefused(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('10000000000.00 USD converted, 20000000000.00 CAD, is not above zero and at most 1000000000000 units'));

        ExchangeRate::of(Currency::of('USD'), Currency::of('CAD'), '2')->convert(Money::of(1_000_000_000_000, Currency::of('USD')));
    }
}
