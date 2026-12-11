<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Application\Contract;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The prices a sellable sold at, which the application keeps: a unit returned without a receipt is worth the lowest
 * of them over the last days, so that a unit bought on sale never comes back at its full price.
 */
interface RecentPrices
{
    /**
     * @return Money|null the lowest price of one unit over the period, in the currency asked; `null` when it did not
     *                    sell then, or not in that currency
     */
    public function lowestPrice(SellableReference $sellable, Currency $currency, DateTimeImmutable $since, DateTimeImmutable $until): ?Money;
}
