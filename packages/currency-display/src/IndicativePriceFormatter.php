<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use IntlDateFormatter;
use Locale;
use NumberFormatter;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * Writes an indicative price for a locale with ICU: both amounts, the date of the rate and its source.
 *
 * **Two dollars side by side are never left ambiguous.** When the two currencies' symbols in the locale share their
 * sign — `$` and `$ US` in `fr_CA`, `CA$` and `$` in `en_US` — each one is written with a symbol that names its
 * country: the locale's own when it does, the one of the locale's language (`$CA` in French), the international
 * English one (`US$`), and the ISO code when none does.
 *
 * The digits go through a float on their way to ICU, exact up to 2^53 minor units, as in phil/money-bundle.
 */
final class IndicativePriceFormatter
{
    public function format(IndicativePrice $price, string $locale): FormattedIndicativePrice
    {
        $saleSymbol = $price->sale->currency->symbol($locale);
        $indicativeSymbol = $price->indicative->currency->symbol($locale);
        $sign = $this->sign($saleSymbol);

        if ('' !== $sign && $sign === $this->sign($indicativeSymbol)) {
            $saleSymbol = $this->explicit($price->sale->currency, $saleSymbol, $locale);
            $indicativeSymbol = $this->explicit($price->indicative->currency, $indicativeSymbol, $locale);
        }

        $dates = new IntlDateFormatter($locale, IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE, 'UTC');

        return new FormattedIndicativePrice(
            $this->amount($price->sale, $saleSymbol, $locale),
            $this->amount($price->indicative, $indicativeSymbol, $locale),
            (string) $dates->format($price->rate->observedOn),
            $price->rate->source,
        );
    }

    /**
     * What a symbol keeps once its letters and spaces are taken away: `$` of `$ US`, `¥` of `CN¥`.
     */
    private function sign(string $symbol): string
    {
        return (string) preg_replace('/[\p{L}\s]+/u', '', $symbol);
    }

    private function explicit(Currency $currency, string $symbol, string $locale): string
    {
        foreach ([$symbol, $currency->symbol(Locale::getPrimaryLanguage($locale)), $currency->symbol('en_001')] as $candidate) {
            if (1 === preg_match('/\p{L}/u', $candidate)) {
                return $candidate;
            }
        }

        return $currency->code;
    }

    private function amount(Money $amount, string $symbol, string $locale): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, $amount->currency->code);
        $formatter->setSymbol(NumberFormatter::CURRENCY_SYMBOL, $symbol);

        return (string) $formatter->format((float) $amount->toDecimal());
    }
}
