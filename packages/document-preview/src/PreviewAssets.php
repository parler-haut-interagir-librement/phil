<?php

declare(strict_types=1);

namespace Phil\DocumentPreview;

use Closure;
use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Internal\ServedAddress;
use Phil\DocumentPreview\Preview\StoredPreview;
use Phil\DocumentPreview\Preview\Thumbnail;

/**
 * What a kept preview adds to the page: the converted PDF, which opens a DOCX or an ODT in the page, and the first
 * pages as images, shown where the browser has no PDF viewer.
 */
final readonly class PreviewAssets
{
    /**
     * @param string|null     $pdfUrl the converted PDF; null for a PDF, which opens at its own address
     * @param list<PageImage> $pages  the first pages, in order
     *
     * @throws InvalidDocument with an address the page cannot carry, or images that are not the first pages in order
     */
    public function __construct(
        public ?string $pdfUrl = null,
        public array $pages = [],
    ) {
        if (null !== $pdfUrl) {
            ServedAddress::check($pdfUrl, 'A converted PDF');
        }
        foreach ($pages as $index => $page) {
            if ($index + 1 !== $page->page) {
                throw InvalidDocument::because(\sprintf('Page images are the first pages in order; page %d comes where page %d belongs.', $page->page, $index + 1));
            }
        }
    }

    /**
     * @param Closure(string): string $url the address the application serves a file of the preview at, from its name
     *
     * @throws InvalidDocument when an address the closure gives cannot be carried by the page
     */
    public static function of(StoredPreview $preview, Closure $url): self
    {
        return new self(
            null === $preview->pdf ? null : $url($preview->pdf),
            array_map(static fn (Thumbnail $page): PageImage => new PageImage($url($page->name), $page->page, $page->width, $page->height), $preview->pages),
        );
    }
}
