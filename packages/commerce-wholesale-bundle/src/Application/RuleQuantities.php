<?php

declare(strict_types=1);

namespace Phil\CommerceWholesaleBundle\Application;

use Override;
use Phil\CommerceBundle\Application\Contract\AllowedQuantities;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\QuantityRange;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceWholesaleBundle\Domain\Model\QuantityRule;

/**
 * Gives the core the quantity rule a product follows, so that a page tells the buyer what the guard would refuse.
 */
final readonly class RuleQuantities implements AllowedQuantities
{
    public function __construct(
        private QuantityRules $rules,
    ) {
    }

    #[Override]
    public function allowedFor(SellableReference $reference, PricingContext $context): ?QuantityRange
    {
        $rule = 'product' === $reference->type ? $this->rules->ruleFor($reference->id, $context->customerGroup) : null;

        return $rule instanceof QuantityRule ? QuantityRange::of($rule->minimum(), $rule->maximum(), $rule->increment()) : null;
    }
}
