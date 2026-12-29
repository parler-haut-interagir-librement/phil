<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application;

use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\Money\Money;
use Phil\Money\SchemaOrg;

/**
 * A product as schema.org reads it, a `Product` with its `Offer`: name — the one given, in the page's locale, else its
 * own —, SKU, page, its attributes and its options as property values, the family of a variant, and the price — the
 * one given, from a price book or a promotion, else the base price — with whether it is still sold, and the price
 * struck through beside it as a `StrikethroughPrice`, the one `StruckPrices` gave.
 */
final class ProductSchema
{
    /**
     * @param array<string, string>|null $attributes the attributes to show — a variant's with its family's, from
     *                                               `ProductVariants::attributesOf()` —; its own when not given
     * @param ReferencePrice|null        $struck     the price struck through, from `StruckPrices`, never one it refused
     * @param Offer|null                 $offer      what the visitor's channel does with it, from `ProductAccess`; the
     *                                               product's own when not given
     *
     * @return array<string, mixed>
     */
    public static function of(Product $product, ?string $url = null, ?Money $price = null, ?string $name = null, ?array $attributes = null, ?ReferencePrice $struck = null, ?Offer $offer = null): array
    {
        $availability = match (true) {
            !$product->isActive() => 'Discontinued',
            !($offer ?? $product->offer())->orderable => 'OutOfStock',
            default => 'InStock',
        };
        $properties = [];

        foreach ([...$attributes ?? $product->attributes(), ...$product->options()] as $property => $value) {
            $properties[] = ['@type' => 'PropertyValue', 'name' => $property, 'value' => $value];
        }

        $struckPrice = $struck instanceof ReferencePrice ? ['@type' => 'UnitPriceSpecification', 'priceType' => 'https://schema.org/StrikethroughPrice', ...SchemaOrg::price($struck->price)] : null;

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $name ?? $product->name(),
            'sku' => $product->sku,
            'inProductGroupWithID' => $product->family(),
            'url' => $url,
            'additionalProperty' => [] === $properties ? null : $properties,
            'offers' => array_filter([
                '@type' => 'Offer',
                ...SchemaOrg::price($price ?? $product->price),
                'priceSpecification' => $struckPrice,
                'availability' => 'https://schema.org/'.$availability,
                'url' => $url,
            ], static fn (array|string|null $value): bool => null !== $value),
        ], static fn (mixed $value): bool => null !== $value);
    }
}
