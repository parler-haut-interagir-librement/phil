<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application\Contract;

/**
 * Whom a member follows, as the application keeps it: what the rule `followed` reads before each member put on a list.
 * With phil/follow-bundle, a few lines on its `Follows` answer it: see the extension points.
 */
interface FollowedMembersInterface
{
    /**
     * Whether the follower follows the member now; a request that still waits for its approval is not a follow.
     */
    public function follows(string $follower, string $member): bool;
}
