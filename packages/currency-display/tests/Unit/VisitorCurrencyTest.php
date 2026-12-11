<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use Phil\CurrencyDisplay\VisitorCurrency;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(VisitorCurrency::class)]
final class VisitorCurrencyTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null, string}>
     */
    public static function visitors(): iterable
    {
        yield 'the choice first' => ['EUR', 'en_US', 'EUR'];
        yield 'a choice not offered falls to the locale' => ['GBP', 'en_US', 'USD'];
        yield 'the region of the locale' => [null, 'en_US', 'USD'];
        yield 'a BCP 47 tag' => [null, 'fr-FR', 'EUR'];
        yield 'a region whose currency is not offered' => [null, 'en_GB', 'CAD'];
        yield 'a locale without a region' => [null, 'fr', 'CAD'];
        yield 'an empty locale' => [null, '', 'CAD'];
        yield 'nothing known' => [null, null, 'CAD'];
        yield 'an empty choice' => ['', 'en_US', 'USD'];
        yield 'a null byte in the locale' => [null, "en_US\0", 'CAD'];
        yield 'a locale of the longest length' => [null, 'en_US@'.str_repeat('x', 94), 'USD'];
        yield 'a locale too long' => [null, 'en_US@'.str_repeat('x', 95), 'CAD'];
        yield 'a locale with keywords' => [null, 'fr_FR@currency=USD;calendar=gregorian', 'EUR'];
    }

    #[DataProvider('visitors')]
    public function testTheCurrencyShownFollowsTheChoiceThenTheLocaleThenTheSale(?string $chosen, ?string $locale, string $shown): void
    {
        $visitor = new VisitorCurrency(Currency::of('CAD'), Currency::of('USD'), Currency::of('EUR'));

        self::assertSame($shown, $visitor->resolve($chosen, $locale, Currency::of('CAD'))->code);
    }

    public function testNothingOfferedLeavesTheSalesCurrency(): void
    {
        self::assertSame('CAD', new VisitorCurrency()->resolve('USD', 'en_US', Currency::of('CAD'))->code);
    }

    public function testTheSalesCurrencyNeedNotBeOffered(): void
    {
        $visitor = new VisitorCurrency(Currency::of('USD'));

        self::assertSame('JPY', $visitor->resolve(null, 'fr_CA', Currency::of('JPY'))->code);
        self::assertSame(Currency::of('USD'), $visitor->resolve('USD', null, Currency::of('JPY')));
    }

    public function testTheOfferedCurrenciesKeepTheirOrderEachOnce(): void
    {
        $visitor = new VisitorCurrency(Currency::of('CAD'), Currency::of('USD'), Currency::of('CAD'), Currency::of('EUR'));

        self::assertSame(['CAD', 'USD', 'EUR'], array_map(static fn (Currency $currency): string => $currency->code, $visitor->offered()));
        self::assertTrue($visitor->offers('USD'));
        self::assertFalse($visitor->offers('GBP'));
        self::assertFalse($visitor->offers('usd'));
        self::assertFalse($visitor->offers(''));
    }

    public function testNothingOffered(): void
    {
        self::assertSame([], new VisitorCurrency()->offered());
    }
}
