<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application\Contract;

use Phil\CommerceCatalogBundle\Domain\Model\Product;

/**
 * Lists the variants and sub-families of a family. `Infrastructure\Doctrine\DoctrineProductRepository` implements it beside
 * `ProductRepository`.
 */
interface ProductFamilies
{
    /**
     * @return list<Product> the products that name it their family — its variants and its sub-families —, withdrawn
     *                       ones included, by SKU
     */
    public function variantsOf(string $family): array;
}
