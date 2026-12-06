<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Application\Contract;

/**
 * Whether a member may reply to another: the author of the thread or of the post replied to. The application answers
 * from the blocks its members set.
 */
interface InteractionsInterface
{
    public function mayReply(string $actor, string $recipient): bool;
}
