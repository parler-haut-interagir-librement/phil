<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Domain\ValueObject;

use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Money;

/**
 * An order line the promotions take below the margin floor: what it comes to once discounted, the least it may come
 * to, and what its units cost the shop.
 */
final readonly class MarginBreach
{
    public function __construct(
        public SellableReference $line,
        public Money $discounted,
        public Money $floor,
        public Money $cost,
    ) {
    }
}
