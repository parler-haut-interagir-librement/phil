<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Phil\DocumentPreview\Exception\PreviewFailed;

/**
 * A page drawn as an image by the converter, not kept yet.
 */
final readonly class RenderedPage
{
    public ImageSize $size;

    /**
     * @throws PreviewFailed with a page before the first, or bytes that are no PNG or JPEG image
     */
    public function __construct(
        public int $page,
        public string $bytes,
    ) {
        if ($page < 1) {
            throw PreviewFailed::because(\sprintf('Pages count from 1; got page %d.', $page));
        }
        $size = ImageSize::read($bytes);
        if (!$size instanceof ImageSize) {
            throw PreviewFailed::because(\sprintf('The image of page %d is no PNG or JPEG image.', $page));
        }
        $this->size = $size;
    }
}
