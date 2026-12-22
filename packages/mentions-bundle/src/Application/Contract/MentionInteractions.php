<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Application\Contract;

use Phil\Resource\ResourceReference;

/**
 * Whether an author may mention a member; the application answers from the blocks its members set. A member who may
 * not be mentioned is left out like one who may not see the content: neither recorded nor notified, and the author is
 * not told why.
 */
interface MentionInteractions
{
    public function mayMention(ResourceReference $author, ResourceReference $member): bool;
}
