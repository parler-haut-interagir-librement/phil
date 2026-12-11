<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Phil\CurrencyDisplay\Exception\RateUnavailable;

/**
 * Where reference rates come from: a central bank, a fixed table, a cache in front of either.
 */
interface ReferenceRateSource
{
    /**
     * The latest rates published on or before the day: a weekend or a bank holiday gives the last business day's.
     *
     * @throws RateUnavailable when the source has nothing on or before the day, or does not answer
     */
    public function quotes(DateTimeImmutable $day): ReferenceQuotes;
}
