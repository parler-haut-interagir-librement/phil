<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application\Contract;

/**
 * What the application says of its teams: who belongs to one — sees its boards, works on their tasks, and may be
 * assigned one — and who manages one — creates its boards, changes their columns, archives them. The bundle never reads
 * the teams themselves.
 */
interface TeamPolicyInterface
{
    public function canSee(string $member, string $team): bool;

    public function canManage(string $member, string $team): bool;
}
