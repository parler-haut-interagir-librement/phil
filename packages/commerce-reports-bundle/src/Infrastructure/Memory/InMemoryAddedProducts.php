<?php

declare(strict_types=1);

namespace Phil\CommerceReportsBundle\Infrastructure\Memory;

use Override;
use Phil\CommerceReportsBundle\Application\Contract\AddedProducts;
use Phil\CommerceReportsBundle\Domain\ValueObject\AddedProduct;
use Phil\ReportingBundle\Domain\ValueObject\Period;

/**
 * Added products given once, for tests and until an application dates its own: those created inside the period, in
 * their order. Without products, none added.
 */
final readonly class InMemoryAddedProducts implements AddedProducts
{
    /**
     * @param list<AddedProduct> $products
     */
    public function __construct(
        private array $products = [],
    ) {
    }

    #[Override]
    public function between(Period $period): iterable
    {
        foreach ($this->products as $product) {
            if ($period->contains($product->addedAt)) {
                yield $product;
            }
        }
    }
}
