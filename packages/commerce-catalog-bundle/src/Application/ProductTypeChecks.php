<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application;

use Phil\CommerceCatalogBundle\Application\Contract\ProductTypes;
use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;

/**
 * Checks the attributes of a product against its type, a variant against its family's type with the attributes it
 * inherits. It reads and writes nothing else.
 */
final readonly class ProductTypeChecks
{
    public function __construct(
        private ProductRepository $products,
        private ProductVariants $variants,
        private ProductTypes $types,
    ) {
    }

    /**
     * The type of a product: its family's for a variant or a sub-family, its own otherwise.
     */
    public function typeOf(Product $product): ?string
    {
        $family = null === $product->family() ? $product : $this->products->find($product->family());

        return $family?->type();
    }

    /**
     * What its type refuses in the attributes it shows; none without a type. A family or a sub-family is checked with
     * its own attributes, without those of its variants.
     *
     * @return array<string, string> attribute → reason, by attribute
     *
     * @throws CatalogRefused when the type is not known
     */
    public function problemsOf(Product $product): array
    {
        $type = $this->typeOf($product);

        return null === $type ? [] : $this->types->problemsOf($type, $this->variants->attributesOf($product));
    }
}
