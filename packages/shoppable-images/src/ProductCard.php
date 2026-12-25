<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;

/**
 * What a hotspot and the product list show of a product: its name, the address of its page, its price as the
 * application formats it, or none when the channel does not show it, and the form that adds it to the cart, or none
 * when it cannot be ordered from the image.
 *
 * The application makes it from its catalogue: a product its channel hides has no card, and a price its channel does
 * not show is left out.
 */
final readonly class ProductCard
{
    /**
     * @throws InvalidShoppableImage without a name, or with an address that is neither http(s) nor a path of the site
     */
    public function __construct(
        public string $sku,
        public string $name,
        public string $url,
        public ?string $price = null,
        public ?AddToCart $addToCart = null,
    ) {
        if ('' === trim($name)) {
            throw InvalidShoppableImage::because('A product card names its product.');
        }
        // Only these keep a `javascript:` or `data:` address, written by whoever fills the catalogue, out of an href.
        if (!Html::isHttp($url) && !Html::isPath($url)) {
            throw InvalidShoppableImage::because(\sprintf('A product page is an http(s) address or a path of the site; got "%s".', $url));
        }
    }
}
