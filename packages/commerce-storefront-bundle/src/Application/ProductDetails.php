<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\ProductAccess;
use Phil\CommerceCatalogBundle\Application\ProductSchema;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Application\ProductTexts;
use Phil\CommerceCatalogBundle\Application\ProductVariants;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;

/**
 * Reads what a product's page shows, through the catalogue's public services: a product hidden from the channel,
 * withdrawn, or reserved to others than the shopper, has no page. A variant the shopper is not offered leaves no trace
 * on its family's page, its values among the choices included.
 */
final readonly class ProductDetails
{
    public function __construct(
        private ProductRepository $products,
        private ProductAccess $access,
        private ProductVariants $variants,
        private ProductTexts $texts,
        private DisplayPrices $prices,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param string|null  $url     the absolute address of the page, for its schema
     * @param Shopper|null $shopper who looks at the page; a guest of no group when null
     */
    public function of(string $sku, ?string $channel, ?string $locale = null, ?string $url = null, ?Shopper $shopper = null): ?ProductView
    {
        $product = $this->products->find($sku);

        if (!$product instanceof Product || !$product->isActive()) {
            return null;
        }

        $shopper ??= Shopper::guest();
        $offer = $this->access->offerTo($product, $channel, $shopper);

        if (Visibility::Hidden === $offer->visibility) {
            return null;
        }

        $now = $this->clock->now();
        $variants = $product->isFamily() ? array_values(array_filter($this->variants->variantsOf($product), static fn (Product $variant): bool => $variant->isActive())) : [];
        $names = $this->texts->of([$product, ...$variants], $locale);
        $reference = SellableReference::of(ProductSellables::TYPE, $product->sku);
        $minimum = $product->isFamily() ? 1 : $this->prices->smallestQuantity($reference, $channel, $now);
        $price = $offer->priceShown && !$product->isFamily() ? $this->prices->of($reference, $channel, $now, quantity: $minimum) : null;
        $views = [];
        $choices = array_fill_keys($product->axes(), []);
        $reserved = $this->access->isReserved($product);

        foreach ($variants as $variant) {
            $reserved = $reserved || $this->access->isReserved($variant);
            $variantOffer = $this->access->offerTo($variant, $channel, $shopper);

            if (Visibility::Hidden === $variantOffer->visibility) {
                continue;
            }

            $variantReference = SellableReference::of(ProductSellables::TYPE, $variant->sku);
            $variantMinimum = $this->prices->smallestQuantity($variantReference, $channel, $now);
            $views[] = new VariantView(
                $variant->sku,
                $names->name($variant),
                $variant->options(),
                $variantOffer->priceShown ? $this->prices->of($variantReference, $channel, $now, quantity: $variantMinimum) : null,
                $variantOffer->orderable,
                $variantMinimum,
            );

            foreach ($variant->options() as $axis => $value) {
                if (!\in_array($value, $choices[$axis] ?? [], true)) {
                    $choices[$axis][] = $value;
                }
            }
        }

        $attributes = $this->variants->attributesOf($product);
        $name = $names->name($product);
        $schema = ProductSchema::of($product, $url, $price, $name, $attributes, offer: $offer);

        // A price the channel hides, or a family's own, which no buyer pays, is not published in the schema either.
        if (!$price instanceof Money) {
            unset($schema['offers']);
        } elseif ($minimum > 1 && \is_array($schema['offers'] ?? null)) {
            $schema['offers']['eligibleQuantity'] = ['@type' => 'QuantitativeValue', 'minValue' => $minimum];
        }

        return new ProductView(
            $product,
            $name,
            $price,
            $offer->orderable && !$product->isFamily(),
            $attributes,
            $choices,
            $views,
            $schema,
            $reserved,
            $minimum,
        );
    }
}
