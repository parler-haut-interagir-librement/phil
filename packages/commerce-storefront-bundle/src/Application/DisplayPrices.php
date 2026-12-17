<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Application\Port\UnitPriceResolver;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Money;

/**
 * The unit price a product page shows: asked of the core's unit price resolvers in the order of their tags — the
 * channel's price books among them —, as the cart will price it, else the product's own price.
 */
final readonly class DisplayPrices
{
    /**
     * @param iterable<SellableResolver>  $sellables the core's sellable resolvers
     * @param iterable<UnitPriceResolver> $prices    the core's unit price resolvers, in the order of their tags
     */
    public function __construct(
        private iterable $sellables,
        private iterable $prices,
    ) {
    }

    public function of(SellableReference $reference, ?string $channel, DateTimeImmutable $at, ?string $customerGroup = null): ?Money
    {
        $sellable = $this->sellable($reference->unconfigured());

        if (!$sellable instanceof Sellable) {
            return null;
        }

        $context = PricingContext::of(1, $at, $customerGroup, $channel);

        foreach ($this->prices as $resolver) {
            $price = $resolver->priceFor($sellable, $context);

            if ($price instanceof Money) {
                return $price;
            }
        }

        return $sellable->unitPrice;
    }

    private function sellable(SellableReference $reference): ?Sellable
    {
        foreach ($this->sellables as $resolver) {
            if ($resolver->supports($reference->type)) {
                return $resolver->resolve($reference);
            }
        }

        return null;
    }
}
