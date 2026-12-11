<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Phil\DocumentPreview\Exception\InvalidDocument;

/**
 * Which pages are drawn as images, and how: the first ones only, enough to see what the document is before opening it.
 */
final readonly class ThumbnailOptions
{
    public const int MAX_PAGES = 20;

    /**
     * @param int      $pages   the first pages drawn, fewer when the document is shorter
     * @param int      $dpi     72 draws an A4 or Letter page about 600 pixels wide
     * @param int|null $quality JPEG only, from 1 to 100; the converter's default when null
     *
     * @throws InvalidDocument with no page or more than MAX_PAGES, a resolution below 1, or a quality out of range
     *                         or given for PNG
     */
    public function __construct(
        public int $pages = 3,
        public int $dpi = 72,
        public ImageFormat $format = ImageFormat::Png,
        public ?int $quality = null,
    ) {
        if ($pages < 1 || $pages > self::MAX_PAGES) {
            throw InvalidDocument::because(\sprintf('A preview draws from 1 to %d pages; got %d.', self::MAX_PAGES, $pages));
        }
        if ($dpi < 1) {
            throw InvalidDocument::because(\sprintf('Pages are drawn at 1 dpi or more; got %d.', $dpi));
        }
        if (null !== $quality && (ImageFormat::Jpeg !== $format || $quality < 1 || $quality > 100)) {
            throw InvalidDocument::because(\sprintf('A quality, from 1 to 100, goes with JPEG only; got %d for %s.', $quality, $format->name));
        }
    }

    /**
     * What tells two sets of options apart in a preview's key: a preview made with other options is made again.
     */
    public function variant(): string
    {
        return \sprintf('%dp-%ddpi-%s%s', $this->pages, $this->dpi, $this->format->value, $this->quality ?? '');
    }
}
