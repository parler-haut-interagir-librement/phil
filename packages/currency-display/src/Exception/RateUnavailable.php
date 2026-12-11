<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Exception;

use DateTimeInterface;
use Phil\Money\Currency;
use RuntimeException;
use Throwable;

/**
 * No rate to show: the source does not quote the currency, has nothing on or before the day, or did not answer.
 *
 * The indicative price is then left out of the page; the sale never depends on it.
 */
final class RateUnavailable extends RuntimeException implements CurrencyDisplayException
{
    public static function notQuoted(Currency $currency, string $source): self
    {
        return new self(\sprintf('%s does not quote %s.', $source, $currency->code));
    }

    public static function nothingOnOrBefore(DateTimeInterface $day, string $source): self
    {
        return new self(\sprintf('%s has no rate on or before %s.', $source, $day->format('Y-m-d')));
    }

    public static function sourceFailed(string $source, string $reason, ?Throwable $previous = null): self
    {
        return new self(\sprintf('%s gave no usable rates: %s', $source, $reason), previous: $previous);
    }
}
