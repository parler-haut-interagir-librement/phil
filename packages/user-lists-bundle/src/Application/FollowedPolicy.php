<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application;

use Override;
use Phil\UserLists\Contract\MembershipPolicyInterface;
use Phil\UserListsBundle\Application\Contract\FollowedMembersInterface;

/**
 * Only the members the owner follows go on their lists. The rule is read when a member is put on a list: one the owner
 * stops following later stays there until the owner takes them off.
 */
final readonly class FollowedPolicy implements MembershipPolicyInterface
{
    public function __construct(
        private FollowedMembersInterface $followed,
    ) {
    }

    #[Override]
    public function mayAdd(string $owner, string $member): bool
    {
        return $this->followed->follows($owner, $member);
    }
}
