<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Policy;

use Override;
use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;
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
    public function refusal(string $member): ?string
    {
        if ($this->trustLevels->allows($member, $this->privilege)) {
            return null;
        }

        return \sprintf('Creating a group opens at the trust level "%s".', $this->trustLevels->ladder()->minimumFor($this->privilege) ?? 'none');
    }
}
