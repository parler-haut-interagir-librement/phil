<?php

declare(strict_types=1);

namespace Phil\CommerceReportsBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\CommerceReportsBundle\Domain\Exception\InvalidFigure;

/**
 * A SKU the catalogue created, at the moment its record was created: when it was added, not when its stock arrived.
 */
final readonly class AddedProduct
{
    /**
     * @throws InvalidFigure when a text is empty or longer than 200 characters
     */
    public function __construct(
        public string $sku,
        public string $product,
        public ?string $category,
        public DateTimeImmutable $addedAt,
    ) {
        Text::required('SKU', $sku);
        Text::required('product', $product);
        Text::optional('category', $category);
    }
}
