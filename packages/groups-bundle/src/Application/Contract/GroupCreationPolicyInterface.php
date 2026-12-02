<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Application\Contract;

/**
 * Who may create a group. The bundle asks the member's trust level by default; an application replaces it to open
 * creation to everyone or keep it to its staff.
 */
interface GroupCreationPolicyInterface
{
    /**
     * Why the member may not create a group, or null when the member may.
     */
    public function refusal(string $member): ?string;
}
