<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Infrastructure\Logistics;

use Override;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceLogisticsBundle\Application\Contract\LineShipping;

/**
 * `LineShipping` of `phil/commerce-logistics-bundle` read from the kind of each product: a digital product or a service
 * never ships, so an order of a workshop alone needs no shipment. A line of another module, or of a product no longer
 * in the catalogue, ships: nothing says otherwise.
 */
final readonly class LogisticsLineShipping implements LineShipping
{
    public function __construct(
        private ProductRepository $products,
    ) {
    }

    #[Override]
    public function ships(OrderLine $line): bool
    {
        if (ProductSellables::TYPE !== $line->reference->type) {
            return true;
        }

        $kind = $this->products->find($line->reference->id)?->kind;

        return !$kind instanceof ProductKind || ProductKind::Physical === $kind;
    }
}
