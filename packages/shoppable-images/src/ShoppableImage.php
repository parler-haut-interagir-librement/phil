<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;

/**
 * An image and the hotspots that lead from its objects to their products.
 *
 * Its text alternative is required: the image shows products, so it is never decorative. Its width and height are
 * those of the file, written on the `img` element so the page keeps its place before it loads.
 */
final readonly class ShoppableImage
{
    public const int MAX_HOTSPOTS = 50;

    /**
     * @param list<Hotspot> $hotspots in reading order: the order of the buttons and of the product list
     *
     * @throws InvalidShoppableImage without a source, a text alternative, a size or a hotspot, or with more than
     *                               MAX_HOTSPOTS of them
     */
    public function __construct(
        public string $source,
        public string $alternative,
        public int $width,
        public int $height,
        public array $hotspots,
    ) {
        Html::checkImage($source, $alternative, $width, $height);
        if ([] === $hotspots) {
            throw InvalidShoppableImage::because('A shoppable image has at least one hotspot.');
        }
        if (\count($hotspots) > self::MAX_HOTSPOTS) {
            throw InvalidShoppableImage::because(\sprintf('A shoppable image has at most %d hotspots; got %d.', self::MAX_HOTSPOTS, \count($hotspots)));
        }
    }

    /**
     * The SKUs of its products, each once, in the order of their first hotspot.
     *
     * @return list<string>
     */
    public function skus(): array
    {
        return array_values(array_unique(array_map(static fn (Hotspot $hotspot): string => $hotspot->sku, $this->hotspots)));
    }
}
