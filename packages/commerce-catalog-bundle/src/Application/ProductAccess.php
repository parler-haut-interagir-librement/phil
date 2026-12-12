<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application;

use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;

/**
 * What a shopper is offered of a product, its reserved sale included: the channel's offer (`ProductAvailability`),
 * then the audience of the product and, for a variant, its family's. A page answers 404 when the offer is hidden.
 *
 * The core's selection port knows the channel, not the buyer: the cart's review and its placing check the audience
 * through `ReservedSales`, and a page asks here before showing the product or its button.
 */
final readonly class ProductAccess
{
    public function __construct(
        private ProductAvailability $availability,
        private ProductRepository $products,
    ) {
    }

    /**
     * @phpstan-impure it reads the products as they are now
     */
    public function offerTo(Product $product, ?string $channel, Shopper $shopper): Offer
    {
        $offer = $this->availability->of($product, $channel);

        foreach ($this->audiences($product) as $audience) {
            $offer = $audience->restrict($offer, $shopper);
        }

        return $offer;
    }

    /**
     * Whether the shopper may buy it as far as its audiences go, whatever the channel offers.
     *
     * @phpstan-impure it reads the products as they are now
     */
    public function admits(Product $product, Shopper $shopper): bool
    {
        return array_all($this->audiences($product), static fn (Audience $audience): bool => $audience->admits($shopper));
    }

    /**
     * Whether its sale, or its family's, is reserved: its page then varies by shopper, so that a shared cache never
     * keeps it — `Cache-Control: private`.
     *
     * @phpstan-impure it reads the products as they are now
     */
    public function isReserved(Product $product): bool
    {
        return [] !== $this->audiences($product);
    }

    /**
     * @return list<Audience>
     */
    private function audiences(Product $product): array
    {
        $family = null === $product->family() ? null : $this->products->find($product->family());

        $audiences = [];

        foreach ([$product->audience(), $family?->audience()] as $audience) {
            if ($audience instanceof Audience) {
                $audiences[] = $audience;
            }
        }

        return $audiences;
    }
}
