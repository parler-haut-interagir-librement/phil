<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\Money\Money;

/**
 * A product as a list shows it, read without its entity: its name in the locale asked, its base price, its attributes,
 * its family and options for a variant, its axes for a family, what the channel offers of it — listed always,
 * orderable or not, its price shown or not —, and what `StruckPrices` reads to strike a price through beside it.
 *
 * A reserved product is listed to the shoppers its audience admits, and to the others when its audience is announced,
 * then not orderable: `reserved` tells a page not to keep the list in a shared cache, and a feed to leave it out.
 */
final readonly class ListedProduct
{
    /**
     * @param array<string, string>  $attributes     attribute → value, by attribute
     * @param array<string, string>  $options        axis → value, for a variant, in no particular order
     * @param list<string>           $axes           the axes of a family's variants
     * @param DateTimeImmutable|null $pricedSince    since when the base price is charged; `null` when unknown
     * @param ReferencePrice|null    $referencePrice the last price the shop actually charged before the base price
     * @param bool                   $reserved       whether its sale, its family's or its sub-family's, is reserved to an audience
     */
    public function __construct(
        public string $sku,
        public ProductKind $kind,
        public string $name,
        public Money $price,
        public string $taxCategory,
        public Offer $offer,
        public array $attributes = [],
        public ?string $family = null,
        public array $options = [],
        public array $axes = [],
        public ?DateTimeImmutable $pricedSince = null,
        public ?ReferencePrice $referencePrice = null,
        public bool $reserved = false,
    ) {
    }

    /**
     * Whether it is a family, chosen through its variants and never sold itself.
     */
    public function isFamily(): bool
    {
        return [] !== $this->axes;
    }

    /**
     * The base price as a reference price, until a reduction started, as `Product::basePriceUntil()` gives it.
     */
    public function basePriceUntil(DateTimeImmutable $reducedSince): ?ReferencePrice
    {
        return ReferencePrice::baseUntil($this->price, $this->pricedSince, $reducedSince);
    }

    /**
     * The same product under another name: its name in a locale.
     */
    public function named(string $name): self
    {
        return clone ($this, ['name' => $name]);
    }

    /**
     * The value of a variant's axis, else of an attribute, by that name.
     */
    public function value(string $name): ?string
    {
        return $this->options[$name] ?? $this->attributes[$name] ?? null;
    }
}
