<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Policy;

use Override;
use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\CuratedList;
use Phil\TrustLevels\Exception\TrustLevelsExceptionInterface;
use Phil\TrustLevels\TrustLevels;

/**
 * The members whose trust level opens a privilege add to the open lists, as the veille asks before any list is opened
 * to everyone: a level is earned by activity and lost with it, which a new account trying to stuff a list has not.
 *
 * A member phil/trust-levels cannot name is refused, as is everyone when the ladder does not name the privilege.
 */
final readonly class TrustPrivilegePolicy implements ContributionPolicyInterface
{
    public function __construct(
        private TrustLevels $trust,
        private string $privilege,
    ) {
    }

    #[Override]
    public function mayContribute(string $member, CuratedList $list): bool
    {
        try {
            return $this->trust->allows($member, $this->privilege);
        } catch (TrustLevelsExceptionInterface) {
            return false;
        }
    }
}
