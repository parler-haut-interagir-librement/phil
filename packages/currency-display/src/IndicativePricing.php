<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use Phil\CurrencyDisplay\Exception\ConversionOutOfRange;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\Money\Currency;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;

/**
 * The indicative price of a sale price in the visitor's currency, at today's rate.
 *
 * Nothing is shown rather than a page failing: no indicative price when the visitor's currency is the sale's, when no
 * rate is known, or when the conversion leaves the native integer.
 */
final readonly class IndicativePricing
{
    public function __construct(
        private ExchangeRates $rates,
        private ClockInterface $clock,
    ) {
    }

    public function of(Money $sale, Currency $visitor): ?IndicativePrice
    {
        if ($sale->currency->equals($visitor)) {
            return null;
        }

        try {
            $rate = $this->rates->rate($sale->currency, $visitor, $this->clock->now());

            return new IndicativePrice($sale, $rate->convert($sale), $rate);
        } catch (RateUnavailable|ConversionOutOfRange) {
            return null;
        }
    }
}
