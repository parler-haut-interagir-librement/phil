<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use SensitiveParameter;

/**
 * The address of a private feed, to show its subscriber once: it cannot be read again, only replaced. Whoever has it
 * hears the podcast in the subscriber's place.
 */
final readonly class IssuedFeed
{
    public function __construct(
        public string $podcast,
        public string $subscriber,
        #[SensitiveParameter]
        public string $url,
    ) {
    }
}
