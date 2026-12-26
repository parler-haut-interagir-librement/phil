<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Functional\App;

use Override;
use Phil\FollowBundle\Application\Follows;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\UserListsBundle\Application\Contract\FollowedMembersInterface;

/**
 * The example of doc/extension-points.md, as it is.
 */
final readonly class FollowedMembers implements FollowedMembersInterface
{
    public function __construct(private Follows $follows)
    {
    }

    #[Override]
    public function follows(string $follower, string $member): bool
    {
        return $this->follows->state($follower, new SubjectReference('member', $member))->follows();
    }
}
