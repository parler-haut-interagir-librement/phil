<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Infrastructure\UserBlocks;

use Override;
use Phil\CommentsBundle\Application\Interactions;
use Phil\Resource\ResourceReference;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;

/**
 * The blocks of phil/user-blocks, a member named there by the identifier of their reference: a member does not reply
 * in a thread opened by a member who blocks them, or whom they block.
 */
final readonly class UserBlocksInteractions implements Interactions
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    #[Override]
    public function mayReply(ResourceReference $actor, ResourceReference $recipient): bool
    {
        return $this->userBlocks->canInteract($actor->id, $recipient->id, Interaction::Reply);
    }
}
