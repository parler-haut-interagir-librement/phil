<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * A price the shop actually charged, and the period it charged it: from `chargedFrom`, included, to `chargedUntil`,
 * excluded. A struck price compares the price shown with one of these, never with a price nobody paid.
 */
final readonly class ReferencePrice
{
    private function __construct(
        public Money $price,
        public DateTimeImmutable $chargedFrom,
        public DateTimeImmutable $chargedUntil,
    ) {
    }

    public static function of(Money $price, DateTimeImmutable $chargedFrom, DateTimeImmutable $chargedUntil): self
    {
        if (!$price->isPositive()) {
            throw InvalidValue::because('A reference price is more than zero.');
        }

        if ($chargedUntil <= $chargedFrom) {
            throw InvalidValue::because('A reference price was charged until a moment after it was first charged.');
        }

        return new self($price, $chargedFrom, $chargedUntil);
    }

    /**
     * A base price as a reference price, charged from the moment it was set until a reduction started; `null` when that
     * moment is unknown or not before the reduction, or for a free price.
     */
    public static function baseUntil(Money $price, ?DateTimeImmutable $pricedSince, DateTimeImmutable $reducedSince): ?self
    {
        if (!$pricedSince instanceof DateTimeImmutable || $reducedSince <= $pricedSince || !$price->isPositive()) {
            return null;
        }

        return new self($price, $pricedSince, $reducedSince);
    }
}
