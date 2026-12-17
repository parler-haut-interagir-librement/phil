<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceCatalogBundle\Application\ListedProduct;

/**
 * A page of the storefront's list: the products shown, and the cursor of the next page, or none at the end.
 */
final readonly class CataloguePage
{
    /**
     * @param list<ListedProduct> $products
     */
    public function __construct(
        public array $products,
        public ?string $next,
    ) {
    }
}
