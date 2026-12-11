<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Phil\Money\Currency;

/**
 * The rates of a reference source, any pair crossed through its reference currency.
 */
final readonly class ReferenceRates implements ExchangeRates
{
    public function __construct(
        private ReferenceRateSource $source,
    ) {
    }

    public function rate(Currency $from, Currency $to, DateTimeImmutable $day): ExchangeRate
    {
        return $this->source->quotes($day)->rate($from, $to);
    }
}
