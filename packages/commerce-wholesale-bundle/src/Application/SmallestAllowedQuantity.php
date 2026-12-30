<?php

declare(strict_types=1);

namespace Phil\CommerceWholesaleBundle\Application;

use Override;
use Phil\CommerceBundle\Application\Contract\SmallestQuantity;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * Gives the core the minimum of the quantity rule a product follows, so that a page asks for the price of a quantity
 * the guard lets through.
 */
final readonly class SmallestAllowedQuantity implements SmallestQuantity
{
    public function __construct(
        private QuantityRules $rules,
    ) {
    }

    #[Override]
    public function smallestOf(SellableReference $reference, PricingContext $context): ?int
    {
        return 'product' === $reference->type ? $this->rules->ruleFor($reference->id, $context->customerGroup)?->minimum() : null;
    }
}
