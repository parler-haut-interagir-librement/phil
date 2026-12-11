<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Phil\DocumentPreview\Exception\PreviewFailed;

/**
 * What the converter made of a document: its PDF, when it was not one already, and its first pages as images.
 */
final readonly class GeneratedPreview
{
    /**
     * @param string|null        $pdf   the converted PDF; null when the document is a PDF, served as it is
     * @param list<RenderedPage> $pages the first pages, in order
     *
     * @throws PreviewFailed without a page, with an empty PDF, or with images that are not the first pages in order
     */
    public function __construct(
        public int $pageCount,
        public ?string $pdf,
        public array $pages,
    ) {
        if ($pageCount < 1) {
            throw PreviewFailed::because(\sprintf('A previewed document has a page at least; got %d.', $pageCount));
        }
        if ('' === $pdf) {
            throw PreviewFailed::because('The converted PDF is empty.');
        }
        foreach ($pages as $index => $page) {
            if ($index + 1 !== $page->page || $page->page > $pageCount) {
                throw PreviewFailed::because(\sprintf('Page images are the first pages in order, up to page %d; page %d comes where page %d belongs.', $pageCount, $page->page, $index + 1));
            }
        }
    }
}
