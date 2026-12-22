<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Application;

use Override;
use Phil\ReactionsBundle\Application\Contract\ReactionInteractions;
use Phil\Resource\ResourceReference;

/**
 * The reactions of an application that keeps no blocks: the access alone decides.
 */
final readonly class AllReactions implements ReactionInteractions
{
    #[Override]
    public function mayReact(string $member, ResourceReference $content): bool
    {
        return true;
    }
}
