<?php

declare(strict_types=1);

namespace Phil\FeedImport\Discovery;

use Phil\FeedImport\Feed\FeedFormat;
use Phil\Url\Url;

/**
 * A feed a site announces, for a person to choose from: its address, the title the page gives it, and the syntax its
 * media type declares — null when the address was given directly and its syntax is read later.
 */
final readonly class DiscoveredFeed
{
    public function __construct(
        public Url $url,
        public ?string $title = null,
        public ?FeedFormat $format = null,
    ) {
    }
}
