<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Policy;

use Override;
use Phil\UserBlocks\Exception\UserBlocksExceptionInterface;
use Phil\UserBlocks\Interaction;
use Phil\UserBlocks\UserBlocks;
use Phil\UserLists\Contract\MembershipPolicyInterface;

/**
 * No member on a list of someone they block, nor of someone who blocks them: a block, by either of them, refuses every
 * interaction of phil/user-blocks, and a list is the source of a feed and of invitations. A mute or an ignore refuses
 * no list.
 *
 * A member phil/user-blocks cannot name is refused: the library tells the owner no reason either way.
 */
final readonly class NotBlockedPolicy implements MembershipPolicyInterface
{
    public function __construct(
        private UserBlocks $blocks,
    ) {
    }

    #[Override]
    public function mayAdd(string $owner, string $member): bool
    {
        try {
            return $this->blocks->canInteract($owner, $member, Interaction::Invitation);
        } catch (UserBlocksExceptionInterface) {
            return false;
        }
    }
}
