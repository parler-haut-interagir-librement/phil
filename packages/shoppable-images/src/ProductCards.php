<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

/**
 * The cards of the products an image points at, written by the application from its catalogue and its routes.
 */
interface ProductCards
{
    /**
     * @param list<string> $skus
     *
     * @return array<string, ProductCard> by SKU; a SKU left out is unknown or hidden, and its hotspots are not shown
     */
    public function cards(array $skus): array;
}
