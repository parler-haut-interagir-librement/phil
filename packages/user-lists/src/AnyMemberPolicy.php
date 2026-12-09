<?php

declare(strict_types=1);

namespace Phil\UserLists;

use Phil\UserLists\Contract\MembershipPolicyInterface;

/**
 * The default membership policy: an owner puts any member on their lists.
 */
final readonly class AnyMemberPolicy implements MembershipPolicyInterface
{
    public function mayAdd(string $owner, string $member): bool
    {
        return true;
    }
}
