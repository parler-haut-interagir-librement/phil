<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Policy;

use Override;
use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;

/**
 * Every member may create a group.
 */
final readonly class OpenCreationPolicy implements GroupCreationPolicyInterface
{
    #[Override]
    public function refusal(string $member): ?string
    {
        return null;
    }
}
