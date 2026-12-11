<?php

declare(strict_types=1);

namespace Phil\DocumentPreview;

use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Internal\ServedAddress;

/**
 * A page of the document drawn as an image, at the address the application serves it.
 */
final readonly class PageImage
{
    /**
     * @throws InvalidDocument with an address the page cannot carry, a page before the first, or no size
     */
    public function __construct(
        public string $url,
        public int $page,
        public int $width,
        public int $height,
    ) {
        ServedAddress::check($url, 'A page image');
        if ($page < 1) {
            throw InvalidDocument::because(\sprintf('Pages count from 1; got page %d.', $page));
        }
        if ($width < 1 || $height < 1) {
            throw InvalidDocument::because(\sprintf('A page image has a width and a height; got %d by %d.', $width, $height));
        }
    }
}
