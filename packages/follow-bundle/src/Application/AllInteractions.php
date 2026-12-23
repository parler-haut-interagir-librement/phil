<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Application;

use Override;
use Phil\FollowBundle\Application\Contract\MemberInteractions;

/**
 * The interactions of an application that keeps no blocks: everything goes through.
 */
final readonly class AllInteractions implements MemberInteractions
{
    #[Override]
    public function mayFollow(string $member, string $other): bool
    {
        return true;
    }

    #[Override]
    public function toNotify(string $actor, array $recipients): array
    {
        return $recipients;
    }
}
