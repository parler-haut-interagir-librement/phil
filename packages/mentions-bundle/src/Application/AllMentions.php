<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Application;

use Override;
use Phil\MentionsBundle\Application\Contract\MentionInteractions;
use Phil\Resource\ResourceReference;

/**
 * The mentions of an application that keeps no blocks: every member may be mentioned.
 */
final readonly class AllMentions implements MentionInteractions
{
    #[Override]
    public function mayMention(ResourceReference $author, ResourceReference $member): bool
    {
        return true;
    }
}
