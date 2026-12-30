<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Contract\SmallestQuantity;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Application\Port\UnitPriceResolver;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Money;

/**
 * The unit price a product page shows: asked of the core's unit price resolvers in the order of their tags — the
 * channel's price books among them —, as the cart will price it, else the product's own price. It is the price of the
 * smallest quantity a line may hold: a resolver may refuse to price fewer units.
 */
final readonly class DisplayPrices
{
    /**
     * @param iterable<SellableResolver>  $sellables  the core's sellable resolvers
     * @param iterable<UnitPriceResolver> $prices     the core's unit price resolvers, in the order of their tags
     * @param iterable<SmallestQuantity>  $quantities the core's smallest quantities
     */
    public function __construct(
        private iterable $sellables,
        private iterable $prices,
        private iterable $quantities = [],
    ) {
    }

    /**
     * The smallest quantity a line may hold of the sellable: one, unless a rule asks for more.
     */
    public function smallestQuantity(SellableReference $reference, ?string $channel, DateTimeImmutable $at, ?string $customerGroup = null): int
    {
        $context = PricingContext::of(1, $at, $customerGroup, $channel);
        $smallest = 1;

        foreach ($this->quantities as $quantity) {
            $smallest = max($smallest, $quantity->smallestOf($reference->unconfigured(), $context) ?? $smallest);
        }

        return $smallest;
    }

    /**
     * @param int|null $quantity the units priced; the smallest quantity a line may hold when null
     */
    public function of(SellableReference $reference, ?string $channel, DateTimeImmutable $at, ?string $customerGroup = null, ?int $quantity = null): ?Money
    {
        $sellable = $this->sellable($reference->unconfigured());

        if (!$sellable instanceof Sellable) {
            return null;
        }

        $context = PricingContext::of($quantity ?? $this->smallestQuantity($reference, $channel, $at, $customerGroup), $at, $customerGroup, $channel);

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
