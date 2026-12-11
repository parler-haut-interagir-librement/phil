<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\CurrencyDisplay\FixedRateSource;
use Phil\CurrencyDisplay\IndicativePrice;
use Phil\CurrencyDisplay\IndicativePricing;
use Phil\CurrencyDisplay\ReferenceQuotes;
use Phil\CurrencyDisplay\ReferenceRates;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(IndicativePricing::class)]
#[CoversClass(IndicativePrice::class)]
final class IndicativePricingTest extends TestCase
{
    public function testASalePriceIsShownInTheVisitorsCurrencyAtTodaysRate(): void
    {
        $sale = Money::ofDecimal('19.99', Currency::of('CAD'));

        $price = $this->pricing('2026-12-09 10:00')->of($sale, Currency::of('USD'));

        self::assertInstanceOf(IndicativePrice::class, $price);
        self::assertSame($sale, $price->sale);
        self::assertSame(['USD', '15.01'], [$price->indicative->currency->code, $price->indicative->toDecimal()]);
        self::assertSame(['CAD', 'USD', '2026-12-08'], [$price->rate->from->code, $price->rate->to->code, $price->rate->observedOn->format('Y-m-d')]);
    }

    public function testNothingIsShownInTheSalesOwnCurrency(): void
    {
        self::assertNull($this->pricing('2026-12-09')->of(Money::ofDecimal('19.99', Currency::of('CAD')), Currency::of('CAD')));
    }

    public function testNothingIsShownWithoutARate(): void
    {
        self::assertNull($this->pricing('2026-12-09')->of(Money::ofDecimal('19.99', Currency::of('CAD')), Currency::of('GBP')));
        self::assertNull($this->pricing('2026-12-07 23:59')->of(Money::ofDecimal('19.99', Currency::of('CAD')), Currency::of('USD')));
    }

    public function testNothingIsShownWhenTheConversionLeavesTheNativeInteger(): void
    {
        self::assertNull($this->pricing('2026-12-09')->of(Money::of(\PHP_INT_MAX, Currency::of('CAD')), Currency::of('USD')));
    }

    private function pricing(string $now): IndicativePricing
    {
        $day = new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'));
        $cad = Currency::of('CAD');
        $quotes = new ReferenceQuotes($cad, $day, 'Bank of Canada', ExchangeRate::ofDecimal(Currency::of('USD'), $cad, '1.3316', $day, 'Bank of Canada')->inverse());

        return new IndicativePricing(new ReferenceRates(new FixedRateSource($quotes)), new MockClock($now));
    }
}
