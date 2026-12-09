<?php

declare(strict_types=1);

namespace Phil\UserLists\Contract;

/**
 * Whether an owner may put a member on their lists: the application's rule, read before each addition. Follows only, as
 * some networks ask; no member who blocked the owner; no member who left the site.
 */
interface MembershipPolicyInterface
{
    public function mayAdd(string $owner, string $member): bool;
}
