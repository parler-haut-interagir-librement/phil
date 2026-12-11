<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use Locale;
use NumberFormatter;
use Phil\Money\Currency;

/**
 * Which currency to show a visitor, among those the application offers to show.
 *
 * The visitor's own choice comes first, then the currency of the region of their locale (`en_US` gives the US
 * dollar, `fr_FR` the euro), then the sale's currency, so that a visitor nothing is known of sees no conversion.
 */
final readonly class VisitorCurrency
{
    /** @var array<string, Currency> */
    private array $offered;

    public function __construct(Currency ...$offered)
    {
        $byCode = [];

        foreach ($offered as $currency) {
            $byCode[$currency->code] = $currency;
        }

        $this->offered = $byCode;
    }

    /**
     * @param string|null $chosen the code the visitor picked, from a menu or a cookie; ignored unless offered
     * @param string|null $locale the visitor's locale, such as `en_US`; a locale without a region names no currency
     */
    public function resolve(?string $chosen, ?string $locale, Currency $sale): Currency
    {
        return $this->offered[$chosen ?? ''] ?? $this->offered[$this->ofLocale($locale)] ?? $sale;
    }

    public function offers(string $code): bool
    {
        return isset($this->offered[$code]);
    }

    /**
     * @return list<Currency> the currencies offered, in the order given, each once
     */
    public function offered(): array
    {
        return array_values($this->offered);
    }

    private function ofLocale(?string $locale): string
    {
        $locale ??= '';

        // The locale may come from a request: ICU refuses some bytes with an error and reads an empty locale as the
        // default one, whose region is not the visitor's.
        $region = 1 === preg_match('/^[A-Za-z0-9_@=;.-]{1,100}\z/', $locale) ? Locale::getRegion($locale) : '';

        // ICU takes the currency from the region alone; any valid language carries it.
        return '' === $region ? '' : new NumberFormatter('en_'.$region, NumberFormatter::CURRENCY)->getTextAttribute(NumberFormatter::CURRENCY_CODE);
    }
}
