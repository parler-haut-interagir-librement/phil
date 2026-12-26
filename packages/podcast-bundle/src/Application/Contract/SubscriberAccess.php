<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Contract;

use Phil\PodcastBundle\Domain\Model\Podcast;

/**
 * Whether who asks for a page may hear the episodes for the subscribers of a podcast. By default, the voters of the
 * application on the attribute `PHIL_PODCAST_LISTEN` answer.
 */
interface SubscriberAccess
{
    public function isSubscriber(Podcast $podcast): bool;
}
