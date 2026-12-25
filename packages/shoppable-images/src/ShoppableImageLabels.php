<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;

/**
 * The words the package adds to a shoppable image, in the language of the page.
 */
final readonly class ShoppableImageLabels
{
    /**
     * @param string $products  the name of the list of the products, for screen readers
     * @param string $addToCart the button that adds a product to the cart; its product's name follows it for screen
     *                          readers
     *
     * @throws InvalidShoppableImage with an empty text
     */
    public function __construct(
        public string $products,
        public string $addToCart,
    ) {
        if ('' === trim($products) || '' === trim($addToCart)) {
            throw InvalidShoppableImage::because('The product list and the add-to-cart button of a shoppable image have a text.');
        }
    }

    public static function english(): self
    {
        return new self('Products in this image', 'Add to cart');
    }

    public static function french(): self
    {
        return new self('Produits de cette image', 'Ajouter au panier');
    }
}
