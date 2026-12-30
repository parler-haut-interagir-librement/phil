<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\Money\Money;

/**
 * A product's page: the product, its name in the page's locale, its price from the channel's price books — none when
 * the channel hides it —, whether it can be ordered, its attributes, the variants a family offers, and its schema.org
 * `Product` for the page's JSON-LD.
 */
final readonly class ProductView
{
    /**
     * @param array<string, string>       $attributes attribute → value
     * @param array<string, list<string>> $choices    axis → values, for a family
     * @param list<VariantView>           $variants   the variants still sold, for a family
     * @param array<string, mixed>        $schema
     * @param bool                        $reserved   whether the page varies by shopper, the sale of the product or of a
     *                                                variant being reserved: no shared cache may keep it
     * @param int                         $minimum    the fewest units a line may hold, whose unit price `$price` is; 1
     *                                                for a family, whose variants each have their own
     */
    public function __construct(
        public Product $product,
        public string $name,
        public ?Money $price,
        public bool $orderable,
        public array $attributes,
        public array $choices,
        public array $variants,
        public array $schema,
        public bool $reserved = false,
        public int $minimum = 1,
    ) {
    }

    /**
     * Whether a buyer can put something of it in the cart: the product itself, or one of its variants.
     */
    public function canBeAdded(): bool
    {
        return $this->product->isFamily() ? array_any($this->variants, static fn (VariantView $variant): bool => $variant->orderable) : $this->orderable;
    }
}
