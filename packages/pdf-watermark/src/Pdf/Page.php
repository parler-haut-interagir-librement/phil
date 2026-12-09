<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

/**
 * A page of the page tree: its reference, its own dictionary, and what it inherits from the nodes above it.
 *
 * @internal
 */
final readonly class Page
{
    /** The entries a page inherits from the nodes of the page tree above it. */
    public const array INHERITED = ['Resources', 'MediaBox', 'CropBox', 'Rotate'];

    public function __construct(
        public Reference $reference,
        public Dictionary $dictionary,
        private Dictionary $inherited,
    ) {
    }

    /**
     * The entry of the page, or the one it inherits.
     */
    public function attribute(string $key): mixed
    {
        return $this->dictionary->has($key) ? $this->dictionary->get($key) : $this->inherited->get($key);
    }
}
