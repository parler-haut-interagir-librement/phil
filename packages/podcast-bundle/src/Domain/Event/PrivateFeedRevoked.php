<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Event;

/**
 * The private feed of a subscriber opens nothing any more.
 */
final readonly class PrivateFeedRevoked
{
    public function __construct(
        public string $podcast,
        public string $subscriber,
    ) {
    }
}
