<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Application;

use Override;
use Phil\Resource\ResourceReference;

/**
 * The interactions of an application that keeps no blocks: every reply is allowed.
 */
final readonly class AllInteractions implements Interactions
{
    #[Override]
    public function mayReply(ResourceReference $actor, ResourceReference $recipient): bool
    {
        return true;
    }
}
