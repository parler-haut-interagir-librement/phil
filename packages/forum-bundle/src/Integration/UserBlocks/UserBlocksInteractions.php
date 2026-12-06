<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Integration\UserBlocks;

use Override;
use Phil\ForumBundle\Application\Contract\InteractionsInterface;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;

/**
 * The blocks of phil/user-blocks: a member does not reply to a member who blocks them, or whom they block.
 */
final readonly class UserBlocksInteractions implements InteractionsInterface
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    #[Override]
    public function mayReply(string $actor, string $recipient): bool
    {
        return $this->userBlocks->canInteract($actor, $recipient, Interaction::Reply);
    }
}
