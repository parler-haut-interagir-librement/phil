<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Integration\TrustLevels;

use Override;
use Phil\ForumBundle\Application\Contract\NewcomersInterface;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLevels;

/**
 * The new accounts by phil/trust-levels: a member is new until their level opens the privilege named, `post_links`
 * by default, the privilege the default ladder opens past its first level.
 */
final readonly class TrustLevelsNewcomers implements NewcomersInterface
{
    public function __construct(
        private TrustLevels $trustLevels,
        private string $privilege = Privilege::POST_LINKS,
    ) {
    }

    #[Override]
    public function isNewcomer(string $member): bool
    {
        return !$this->trustLevels->allows($member, $this->privilege);
    }
}
