<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Application\Contract;

use Phil\Resource\ResourceReference;

/**
 * Whether a member may react to a content, from the blocks between them and its author. A refusal reads like any
 * other refusal of the access, so it never tells that a block exists.
 */
interface ReactionInteractions
{
    public function mayReact(string $member, ResourceReference $content): bool;
}
