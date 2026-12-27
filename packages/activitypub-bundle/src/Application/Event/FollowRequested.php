<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Event;

use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;

/**
 * A Follow of an actor of the site that approves its followers by hand waits for its answer: tell the member, then call
 * `Followers::accept()` or `Followers::reject()`.
 */
final readonly class FollowRequested
{
    public function __construct(
        public LocalActor $followed,
        public FollowRequest $request,
    ) {
    }
}
