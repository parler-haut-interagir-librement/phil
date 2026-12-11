<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CurrencyDisplay\Exception\InvalidRate;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\CurrencyDisplay\FixedRateSource;
use Phil\CurrencyDisplay\ReferenceQuotes;
use Phil\CurrencyDisplay\ReferenceRates;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReferenceQuotes::class)]
#[CoversClass(ReferenceRates::class)]
#[CoversClass(FixedRateSource::class)]
#[CoversClass(RateUnavailable::class)]
final class ReferenceQuotesTest extends TestCase
{
    public function testAQuotedCurrencyIsReachedFromAndToTheReference(): void
    {
        $quotes = $this->quotes();

        self::assertSame('0.7510', $quotes->rate(Currency::of('CAD'), Currency::of('USD'))->toDecimal(4));
        self::assertSame('1.3316', $quotes->rate(Currency::of('USD'), Currency::of('CAD'))->toDecimal(4));
        self::assertSame(['CAD', 'USD'], [$quotes->rate(Currency::of('CAD'), Currency::of('USD'))->from->code, $quotes->rate(Currency::of('CAD'), Currency::of('USD'))->to->code]);
    }

    public function testTwoQuotedCurrenciesCrossThroughTheReference(): void
    {
        $rate = $this->quotes()->rate(Currency::of('USD'), Currency::of('EUR'));

        self::assertSame(['USD', 'EUR', 3329, 3653], [$rate->from->code, $rate->to->code, $rate->numerator, $rate->denominator]);
        self::assertSame('Bank of Canada', $rate->source);
        self::assertEquals(new DateTimeImmutable('2026-12-04', new DateTimeZone('UTC')), $rate->observedOn);
    }

    public function testACurrencyToItselfIsOne(): void
    {
        foreach (['CAD', 'USD'] as $code) {
            $rate = $this->quotes()->rate(Currency::of($code), Currency::of($code));

            self::assertSame([1, 1], [$rate->numerator, $rate->denominator]);
        }
    }

    public function testACurrencyNotQuotedIsUnavailable(): void
    {
        $this->expectException(RateUnavailable::class);
        $this->expectExceptionMessageIs('Bank of Canada does not quote GBP.');

        $this->quotes()->rate(Currency::of('CAD'), Currency::of('GBP'));
    }

    public function testACurrencyNotQuotedIsUnavailableOnEitherSide(): void
    {
        $this->expectException(RateUnavailable::class);
        $this->expectExceptionMessageIs('Bank of Canada does not quote GBP.');

        $this->quotes()->rate(Currency::of('GBP'), Currency::of('CAD'));
    }

    public function testTheQuotedCurrenciesStartWithTheReference(): void
    {
        self::assertSame(['CAD', 'USD', 'EUR'], array_map(static fn (Currency $currency): string => $currency->code, $this->quotes()->currencies()));
    }

    public function testALaterQuoteOfTheSameCurrencyReplacesTheEarlierOne(): void
    {
        $day = new DateTimeImmutable('2026-12-04', new DateTimeZone('UTC'));
        $cad = Currency::of('CAD');
        $quotes = new ReferenceQuotes(
            $cad,
            $day,
            'x',
            ExchangeRate::ofDecimal($cad, Currency::of('USD'), '0.7', $day, 'x'),
            ExchangeRate::ofDecimal($cad, Currency::of('USD'), '0.75', $day, 'x'),
        );

        self::assertSame('0.75', $quotes->rate($cad, Currency::of('USD'))->toDecimal(2));
        self::assertCount(2, $quotes->currencies());
    }

    public function testAQuoteFromAnotherCurrencyIsRefused(): void
    {
        $day = new DateTimeImmutable('2026-12-04', new DateTimeZone('UTC'));

        $this->expectException(InvalidRate::class);
        $this->expectExceptionMessageIs('A reference quote goes from CAD, not from USD.');

        new ReferenceQuotes(Currency::of('CAD'), $day, 'x', ExchangeRate::ofDecimal(Currency::of('USD'), Currency::of('CAD'), '1.3316', $day, 'x'));
    }

    public function testFixedRatesServeEveryDayFromTheirOwn(): void
    {
        $rates = new ReferenceRates(new FixedRateSource($this->quotes()));

        self::assertSame('1.3316', $rates->rate(Currency::of('USD'), Currency::of('CAD'), new DateTimeImmutable('2026-12-04 00:00', new DateTimeZone('America/Toronto')))->toDecimal(4));
        self::assertSame('1.3316', $rates->rate(Currency::of('USD'), Currency::of('CAD'), new DateTimeImmutable('2027-03-01'))->toDecimal(4));
    }

    public function testFixedRatesAreUnavailableBeforeTheirDay(): void
    {
        $rates = new ReferenceRates(new FixedRateSource($this->quotes()));

        $this->expectException(RateUnavailable::class);
        $this->expectExceptionMessageIs('Bank of Canada has no rate on or before 2026-12-03.');

        $rates->rate(Currency::of('USD'), Currency::of('CAD'), new DateTimeImmutable('2026-12-03 23:59'));
    }

    private function quotes(): ReferenceQuotes
    {
        $day = new DateTimeImmutable('2026-12-04', new DateTimeZone('UTC'));
        $cad = Currency::of('CAD');

        return new ReferenceQuotes(
            $cad,
            $day,
            'Bank of Canada',
            ExchangeRate::ofDecimal(Currency::of('USD'), $cad, '1.3316', $day, 'Bank of Canada')->inverse(),
            ExchangeRate::ofDecimal(Currency::of('EUR'), $cad, '1.4612', $day, 'Bank of Canada')->inverse(),
        );
    }
}
