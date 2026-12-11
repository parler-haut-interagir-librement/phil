<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Fixture;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\CurrencyDisplay\ReferenceQuotes;
use Phil\CurrencyDisplay\ReferenceRateSource;
use Phil\Money\Currency;

/**
 * A source that records the days it is asked, and answers 0.75 US dollar per Canadian dollar or fails as told.
 */
final class CountingRateSource implements ReferenceRateSource
{
    /** @var list<string> */
    public array $asked = [];

    public function __construct(
        private readonly bool $fails = false,
    ) {
    }

    public function quotes(DateTimeImmutable $day): ReferenceQuotes
    {
        $this->asked[] = $day->format('Y-m-d');

        if ($this->fails) {
            throw RateUnavailable::nothingOnOrBefore($day, 'x');
        }

        $observedOn = new DateTimeImmutable('2026-12-04', new DateTimeZone('UTC'));
        $cad = Currency::of('CAD');

        return new ReferenceQuotes($cad, $observedOn, 'x', ExchangeRate::ofDecimal($cad, Currency::of('USD'), '0.75', $observedOn, 'x'));
    }
}
