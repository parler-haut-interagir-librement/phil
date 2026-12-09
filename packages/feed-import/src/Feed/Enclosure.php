<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

use Phil\Url\Url;

/**
 * A file an entry points to — an episode of a podcast, an image, a document —, kept as its address: the importer
 * never downloads it. Its media type and its length are what the feed declares, unchecked.
 */
final readonly class Enclosure
{
    public function __construct(
        public Url $url,
        public ?string $type = null,
        public ?int $length = null,
    ) {
    }
}
