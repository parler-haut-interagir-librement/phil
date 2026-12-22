<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Infrastructure\UserBlocks;

use Override;
use Phil\MentionsBundle\Application\Contract\MentionInteractions;
use Phil\Resource\ResourceReference;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;

/**
 * The blocks of phil/user-blocks, a member named there by the identifier of their reference: an author does not
 * mention a member who blocks them, or whom they block.
 */
final readonly class UserBlocksMentions implements MentionInteractions
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    #[Override]
    public function mayMention(ResourceReference $author, ResourceReference $member): bool
    {
        return $this->userBlocks->canInteract($author->id, $member->id, Interaction::Mention);
    }
}
