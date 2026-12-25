<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;

/**
 * An object of the image that leads to a product, named by the product's SKU.
 */
final readonly class Hotspot
{
    public const int MAX_SKU_LENGTH = 64;

    /**
     * @throws InvalidShoppableImage without a SKU, or with one that is too long, holds a control character or is not UTF-8
     */
    public function __construct(
        public Position $position,
        public string $sku,
    ) {
        if ('' === trim($sku)) {
            throw InvalidShoppableImage::because('A hotspot names the SKU of its product.');
        }
        if (!self::isSku($sku)) {
            throw InvalidShoppableImage::because(\sprintf('A SKU is at most %d characters of UTF-8, none of them a control character.', self::MAX_SKU_LENGTH));
        }
    }

    /**
     * Whether a text can name a product: what an editor checks before it makes a hotspot.
     */
    public static function isSku(string $sku): bool
    {
        return '' !== trim($sku) && 1 === preg_match(\sprintf('/^[^\p{Cc}]{1,%d}$/Du', self::MAX_SKU_LENGTH), $sku);
    }
}
