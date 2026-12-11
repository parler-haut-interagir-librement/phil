<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\Money\Currency;

/**
 * The rate between two currencies on a day, whatever the source.
 */
interface ExchangeRates
{
    /**
     * @throws RateUnavailable when no rate between the two currencies is known on or before the day
     */
    public function rate(Currency $from, Currency $to, DateTimeImmutable $day): ExchangeRate;
}
