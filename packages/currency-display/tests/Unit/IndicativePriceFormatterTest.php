<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\CurrencyDisplay\FormattedIndicativePrice;
use Phil\CurrencyDisplay\IndicativePrice;
use Phil\CurrencyDisplay\IndicativePriceFormatter;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndicativePriceFormatter::class)]
#[CoversClass(FormattedIndicativePrice::class)]
final class IndicativePriceFormatterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string, string, string}>
     */
    public static function prices(): iterable
    {
        // Two dollars: each one names its country.
        yield 'French of Canada' => ['CAD', 'USD', 'fr_CA', "19,99\u{a0}\$CA", "15,01\u{a0}\$\u{a0}US", '8 déc. 2026'];
        yield 'English of the United States' => ['CAD', 'USD', 'en_US', 'CA$19.99', 'US$15.01', 'Dec 8, 2026'];
        yield 'German, through international English' => ['CAD', 'USD', 'de_DE', "19,99\u{a0}CA\$", "15,01\u{a0}US\$", '08.12.2026'];
        // Two signs apart: each keeps the locale's symbol.
        yield 'a dollar and a euro' => ['CAD', 'EUR', 'fr_CA', "19,99\u{a0}\$", "13,68\u{a0}€", '8 déc. 2026'];
        yield 'a dollar and a yen' => ['CAD', 'JPY', 'fr_CA', "19,99\u{a0}\$", "2\u{a0}191\u{a0}¥", '8 déc. 2026'];
        // Two yens: the Chinese one already names itself in English.
        yield 'a yen and a yuan' => ['JPY', 'CNY', 'en_US', 'JP¥2,191', 'CN¥113.60', 'Dec 8, 2026'];
    }

    #[DataProvider('prices')]
    public function testBothAmountsAreWrittenForTheLocaleWithoutAmbiguity(string $from, string $to, string $locale, string $sale, string $indicative, string $date): void
    {
        $formatted = new IndicativePriceFormatter()->format($this->price($from, $to), $locale);

        self::assertSame([$sale, $indicative, $date, 'Bank of Canada'], [$formatted->sale, $formatted->indicative, $formatted->rateDate, $formatted->source]);
    }

    public function testASymbolNamingNoCountryInAnyLocaleFallsBackToTheCode(): void
    {
        $day = new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'));
        $euro = Currency::of('EUR');
        $price = new IndicativePrice(Money::of(1999, $euro), Money::of(1999, $euro), ExchangeRate::ofRatio($euro, $euro, 1, 1, $day, 'x'));

        $formatted = new IndicativePriceFormatter()->format($price, 'en_US');

        self::assertSame(['EUR 19.99', 'EUR 19.99'], [str_replace("\u{a0}", ' ', $formatted->sale), str_replace("\u{a0}", ' ', $formatted->indicative)]);
    }

    private function price(string $from, string $to): IndicativePrice
    {
        $day = new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'));
        $rates = ['CAD' => '1', 'USD' => '0.7510', 'EUR' => '0.6843', 'JPY' => '109.6131', 'CNY' => '5.6834'];
        $sales = ['CAD' => '19.99', 'JPY' => '2191'];
        $rate = ExchangeRate::ofDecimal(Currency::of('CAD'), Currency::of($from), $rates[$from], $day, 'Bank of Canada')
            ->inverse()
            ->then(ExchangeRate::ofDecimal(Currency::of('CAD'), Currency::of($to), $rates[$to], $day, 'Bank of Canada'));
        $sale = Money::ofDecimal($sales[$from], Currency::of($from));

        return new IndicativePrice($sale, $rate->convert($sale), $rate);
    }
}
