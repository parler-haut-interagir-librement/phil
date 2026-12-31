<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Contract;

use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\QuantityRange;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * Tells the quantities a line may hold of a sellable, for a page that says so before the buyer adds it to a cart: a
 * `UnitPriceResolver` may refuse the others. The wholesale module implements it, for its quantity rules; so may an
 * application whose own resolver refuses quantities.
 *
 * A service implementing it is tagged `phil_commerce.allowed_quantities` by autoconfiguration; of several answers, a
 * quantity must be in all.
 */
interface AllowedQuantities
{
    /**
     * The quantities allowed to the context's customer group and channel, whatever the context's own quantity; `null`
     * when this service has no rule for the sellable.
     */
    public function allowedFor(SellableReference $reference, PricingContext $context): ?QuantityRange;
}
