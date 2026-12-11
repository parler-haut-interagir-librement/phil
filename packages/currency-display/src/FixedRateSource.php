<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Phil\CurrencyDisplay\Exception\RateUnavailable;

/**
 * Rates set by the application itself, from its configuration or a test: the same quotes for every day from the day
 * they were observed.
 */
final readonly class FixedRateSource implements ReferenceRateSource
{
    public function __construct(
        private ReferenceQuotes $quotes,
    ) {
    }

    public function quotes(DateTimeImmutable $day): ReferenceQuotes
    {
        if ($this->quotes->observedOn->format('Y-m-d') > $day->format('Y-m-d')) {
            throw RateUnavailable::nothingOnOrBefore($day, $this->quotes->source);
        }

        return $this->quotes;
    }
}
