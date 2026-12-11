<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

/**
 * A page image kept with a preview, under its name in the store.
 */
final readonly class Thumbnail
{
    public function __construct(
        public int $page,
        public string $name,
        public ImageFormat $format,
        public int $width,
        public int $height,
    ) {
    }
}
