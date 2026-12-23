<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Infrastructure\UserBlocks;

use Override;
use Phil\FollowBundle\Application\Contract\MemberInteractions;
use Phil\UserBlocks\Content;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;

/**
 * The measures of phil/user-blocks: a block refuses a follow both ways, and a block, an ignore or a mute silences the
 * notifications of what the other does.
 */
final readonly class UserBlocksInteractions implements MemberInteractions
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    #[Override]
    public function mayFollow(string $member, string $other): bool
    {
        return $this->userBlocks->canInteract($member, $other, Interaction::Follow);
    }

    #[Override]
    public function toNotify(string $actor, array $recipients): array
    {
        return $this->userBlocks->recipientsToNotify(new Content($actor), $recipients);
    }
}
