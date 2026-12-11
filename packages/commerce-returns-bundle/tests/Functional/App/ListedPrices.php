<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Functional\App;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceReturnsBundle\Application\Contract\RecentPrices;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The application's prices, as a history of sales would give them: every sellable sold at 10.00 lately.
 */
final class ListedPrices implements RecentPrices
{
    #[Override]
    public function lowestPrice(SellableReference $sellable, Currency $currency, DateTimeImmutable $since, DateTimeImmutable $until): Money
    {
        return Money::of(1_000, $currency);
    }
}
