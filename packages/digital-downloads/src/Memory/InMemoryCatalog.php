<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Memory;

use Override;
use Phil\DigitalDownloads\Contract\Catalog;
use Phil\DigitalDownloads\Product;

/**
 * A catalogue held in memory, for tests and for applications whose few products live in their code.
 */
final class InMemoryCatalog implements Catalog
{
    /** @var array<string, Product> */
    private array $products = [];

    /**
     * @param list<Product> $products
     */
    public function __construct(array $products = [])
    {
        foreach ($products as $product) {
            $this->put($product);
        }
    }

    /**
     * Adds the product, or replaces the one of the same identifier.
     */
    public function put(Product $product): void
    {
        $this->products[$product->id] = $product;
    }

    #[Override]
    public function product(string $id): ?Product
    {
        return $this->products[$id] ?? null;
    }
}
