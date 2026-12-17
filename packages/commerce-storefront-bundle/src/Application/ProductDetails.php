<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\ProductAvailability;
use Phil\CommerceCatalogBundle\Application\ProductSchema;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Application\ProductTexts;
use Phil\CommerceCatalogBundle\Application\ProductVariants;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;

/**
 * Reads what a product's page shows, through the catalogue's public services: a product hidden from the channel, or
 * withdrawn, has no page.
 */
final readonly class ProductDetails
{
    public function __construct(
        private ProductRepository $products,
        private ProductAvailability $availability,
        private ProductVariants $variants,
        private ProductTexts $texts,
        private DisplayPrices $prices,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param string|null $url the absolute address of the page, for its schema
     */
    public function of(string $sku, ?string $channel, ?string $locale = null, ?string $url = null): ?ProductView
    {
        $product = $this->products->find($sku);

        if (!$product instanceof Product || !$product->isActive()) {
            return null;
        }

        $offer = $this->availability->of($product, $channel);

        if (Visibility::Hidden === $offer->visibility) {
            return null;
        }

        $now = $this->clock->now();
        $variants = $product->isFamily() ? array_values(array_filter($this->variants->variantsOf($product), static fn (Product $variant): bool => $variant->isActive())) : [];
        $names = $this->texts->of([$product, ...$variants], $locale);
        $price = $offer->priceShown && !$product->isFamily() ? $this->prices->of(SellableReference::of(ProductSellables::TYPE, $product->sku), $channel, $now) : null;
        $views = [];

        foreach ($variants as $variant) {
            $variantOffer = $this->availability->of($variant, $channel);

            if (Visibility::Hidden === $variantOffer->visibility) {
                continue;
            }

            $views[] = new VariantView(
                $variant->sku,
                $names->name($variant),
                $variant->options(),
                $variantOffer->priceShown ? $this->prices->of(SellableReference::of(ProductSellables::TYPE, $variant->sku), $channel, $now) : null,
                $variantOffer->orderable,
            );
        }

        $attributes = $this->variants->attributesOf($product);
        $name = $names->name($product);
        $schema = ProductSchema::of($product, $url, $price, $name, $attributes);

        // A price the channel hides, or a family's own, which no buyer pays, is not published in the schema either.
        if (!$price instanceof Money) {
            unset($schema['offers']);
        }

        return new ProductView(
            $product,
            $name,
            $price,
            $offer->orderable && !$product->isFamily(),
            $attributes,
            $product->isFamily() ? $this->variants->choices($product) : [],
            $views,
            $schema,
        );
    }
}
