<?php

declare(strict_types=1);

namespace Phil\QaBundle\Integration\UserBlocks;

use Override;
use Phil\QaBundle\Application\Contract\InteractionsInterface;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;

/**
 * The blocks of phil/user-blocks: one between two members, whoever took it, refuses the answers and votes of each on
 * the posts of the other.
 */
final readonly class UserBlocksInteractions implements InteractionsInterface
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    #[Override]
    public function mayAnswer(string $member, string $author): bool
    {
        return $this->userBlocks->canInteract($member, $author, Interaction::Reply);
    }

    #[Override]
    public function mayVote(string $member, string $author): bool
    {
        return $this->userBlocks->canInteract($member, $author, Interaction::Reaction);
    }
}
