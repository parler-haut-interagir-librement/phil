<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Event;

/**
 * A subscriber has a private feed, in place of the one they had. The token is not in the event.
 */
final readonly class PrivateFeedIssued
{
    public function __construct(
        public string $podcast,
        public string $subscriber,
    ) {
    }
}
