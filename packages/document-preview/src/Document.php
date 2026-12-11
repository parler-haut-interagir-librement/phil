<?php

declare(strict_types=1);

namespace Phil\DocumentPreview;

use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Internal\ServedAddress;

/**
 * A document to preview: the address it is served at, the title a reader knows it by, its format and its size.
 *
 * The format is the one the application confirmed when the file was received, with FormatSniffer; the page shows the
 * document under that format's media type.
 */
final readonly class Document
{
    /**
     * @param int|null $byteSize shown beside the link, so a reader on a metered connection knows what it costs
     *
     * @throws InvalidDocument without a title, with a negative size, or with an address that is neither http(s) nor a
     *                         path of the site, or that carries a fragment
     */
    public function __construct(
        public string $url,
        public string $title,
        public DocumentFormat $format,
        public ?int $byteSize = null,
    ) {
        ServedAddress::check($url, 'A document');
        if ('' === trim($title)) {
            throw InvalidDocument::because('A document has a title: it names the preview for screen readers.');
        }
        if (null !== $byteSize && $byteSize < 0) {
            throw InvalidDocument::because(\sprintf("A document's size is not negative; got %d.", $byteSize));
        }
    }
}
