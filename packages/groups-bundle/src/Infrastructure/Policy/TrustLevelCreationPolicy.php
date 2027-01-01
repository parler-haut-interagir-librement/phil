<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Policy;

use Override;
use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;
use Phil\GroupsBundle\Application\CreationRefusal;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLevels;

/**
 * A member may create a group once the trust level opens the privilege, `create_group` by default.
 */
final readonly class TrustLevelCreationPolicy implements GroupCreationPolicyInterface
{
    public function __construct(
        private TrustLevels $trustLevels,
        private string $privilege = Privilege::CREATE_GROUP,
    ) {
    }

    #[Override]
    public function refusal(string $member): ?CreationRefusal
    {
        if ($this->trustLevels->allows($member, $this->privilege)) {
            return null;
        }

        $level = $this->trustLevels->ladder()->minimumFor($this->privilege);

        return null === $level
            ? new CreationRefusal('No trust level opens the creation of a group.', 'refused.no_level')
            : new CreationRefusal(\sprintf('Creating a group opens at the trust level "%s".', $level), 'refused.level', ['level' => $level]);
    }
}
