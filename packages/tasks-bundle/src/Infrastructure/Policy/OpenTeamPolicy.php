<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Infrastructure\Policy;

use Override;
use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;

/**
 * Every member belongs to every team and manages it: for an application of one team, or for tests. An application of
 * several teams replaces it with its own policy.
 */
final readonly class OpenTeamPolicy implements TeamPolicyInterface
{
    #[Override]
    public function canSee(string $member, string $team): bool
    {
        return true;
    }

    #[Override]
    public function canManage(string $member, string $team): bool
    {
        return true;
    }
}
