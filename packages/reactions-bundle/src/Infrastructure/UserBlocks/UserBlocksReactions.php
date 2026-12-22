<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Infrastructure\UserBlocks;

use Override;
use Phil\ReactionsBundle\Application\Contract\ContentAuthors;
use Phil\ReactionsBundle\Application\Contract\ReactionInteractions;
use Phil\Resource\ResourceReference;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;

/**
 * The blocks of phil/user-blocks: a member does not react to the content of a member who blocks them, or whom they
 * block. A content without an author takes every reaction.
 */
final readonly class UserBlocksReactions implements ReactionInteractions
{
    public function __construct(
        private UserBlocks $userBlocks,
        private ContentAuthors $authors,
    ) {
    }

    #[Override]
    public function mayReact(string $member, ResourceReference $content): bool
    {
        $author = $this->authors->authorOf($content);

        return null === $author || $this->userBlocks->canInteract($member, $author, Interaction::Reaction);
    }
}
