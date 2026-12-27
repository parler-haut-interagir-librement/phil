<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture;

use Override;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;

final class Products implements ProductRepository
{
    /** @var array<string, Product> */
    private array $products = [];

    #[Override]
    public function find(string $sku): ?Product
    {
        return $this->products[$sku] ?? null;
    }

    #[Override]
    public function add(Product $product): void
    {
        $this->products[$product->sku] = $product;
    }
}
