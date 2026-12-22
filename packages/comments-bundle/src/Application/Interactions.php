<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Application;

use Phil\Resource\ResourceReference;

/**
 * Whether a member may reply in a thread opened by another; the application answers from the blocks its members set.
 */
interface Interactions
{
    public function mayReply(ResourceReference $actor, ResourceReference $recipient): bool;
}
