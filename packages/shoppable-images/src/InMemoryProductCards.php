<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

/**
 * Product cards given once, for tests and for pages whose products are known in advance.
 */
final readonly class InMemoryProductCards implements ProductCards
{
    /** @var array<string, ProductCard> */
    private array $cards;

    public function __construct(ProductCard ...$cards)
    {
        $bySku = [];
        foreach ($cards as $card) {
            $bySku[$card->sku] = $card;
        }
        $this->cards = $bySku;
    }

    public function cards(array $skus): array
    {
        return array_intersect_key($this->cards, array_flip($skus));
    }
}
