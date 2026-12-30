<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Contract;

use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * Tells the smallest quantity a line may hold of a sellable, for a page that shows a price before anything is in a
 * cart: a `UnitPriceResolver` may refuse a smaller one. The wholesale module implements it, for its quantity rules; so
 * does an application whose own resolver refuses quantities.
 *
 * A service implementing it is tagged `phil_commerce.smallest_quantity` by autoconfiguration; of several answers, the
 * greatest holds.
 */
interface SmallestQuantity
{
    /**
     * The smallest quantity allowed to the context's customer group and channel, whatever the context's own quantity;
     * `null` when this service has no rule for the sellable.
     */
    public function smallestOf(SellableReference $reference, PricingContext $context): ?int;
}
