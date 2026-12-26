<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Event;

use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

/**
 * A signed activity from a server the site federates with, that the bundle does not handle itself: a reply, a like,
 * an announce, a report. Its listener moderates it and keeps it, or drops it; the inbox has answered 202 already.
 */
final readonly class ActivityReceived
{
    /**
     * @param ?LocalActor $recipient the actor of the inbox, null for the shared inbox
     */
    public function __construct(
        public Activity $activity,
        public RemoteActor $sender,
        public ?LocalActor $recipient,
    ) {
    }
}
