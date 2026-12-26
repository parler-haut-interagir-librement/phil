<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Contract;

use Phil\PodcastBundle\Domain\Model\Podcast;

/**
 * Whether the holder of a private feed is still a subscriber, asked each time the feed is used: a subscription that ends
 * closes the feed without waiting for it to be revoked. Without this port, a feed opens until it is revoked.
 */
interface SubscriberStanding
{
    /**
     * @param string $subscriber the identifier the feed was issued to
     */
    public function isActive(Podcast $podcast, string $subscriber): bool;
}
