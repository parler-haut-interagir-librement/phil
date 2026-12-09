<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Sending;

use Phil\Url\Url;

/**
 * The Webmention endpoint of a target, and where it was found, so that a failed sending can be explained.
 */
final readonly class Endpoint
{
    public function __construct(
        public Url $url,
        public DiscoveredBy $discoveredBy,
    ) {
    }
}
