<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\Money\Money;

/**
 * The price of an ad: an amount, free, a swap, or left unstated. Free is not a price of zero, and a swap is not one
 * without a price: a search tells them apart.
 */
final readonly class Price
{
    /** An amount stays exact in a number of JavaScript, and in a `BIGINT`. */
    public const int MAX_MINOR_UNITS = 1_000_000_000_000;

    private function __construct(
        public PriceKind $kind,
        public ?Money $amount,
    ) {
    }

    /**
     * @throws InvalidAd when the amount is not above zero, or above {@see self::MAX_MINOR_UNITS}
     */
    public static function amount(Money $amount): self
    {
        if (!$amount->isPositive() || $amount->minorUnits > self::MAX_MINOR_UNITS) {
            throw InvalidAd::because(AdProblem::InvalidPrice, \sprintf('A price is above zero and at most %d minor units; what is given away is free, not at zero.', self::MAX_MINOR_UNITS));
        }

        return new self(PriceKind::Amount, $amount);
    }

    public static function free(): self
    {
        return new self(PriceKind::Free, null);
    }

    public static function swap(): self
    {
        return new self(PriceKind::Swap, null);
    }

    public static function unstated(): self
    {
        return new self(PriceKind::Unstated, null);
    }
}
