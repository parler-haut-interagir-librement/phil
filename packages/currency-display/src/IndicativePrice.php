<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use Phil\Money\Money;

/**
 * A price shown in the visitor's currency beside the price the sale is made at, with the rate it was converted by.
 *
 * Only `$sale` is ever charged: `$indicative` is an approximation, dated by `$rate->observedOn`.
 */
final readonly class IndicativePrice
{
    public function __construct(
        public Money $sale,
        public Money $indicative,
        public ExchangeRate $rate,
    ) {
    }
}
