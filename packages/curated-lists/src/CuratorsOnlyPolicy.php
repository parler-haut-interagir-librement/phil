<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use Phil\CuratedLists\Contract\ContributionPolicyInterface;

/**
 * The default contribution policy: nobody but its curators adds to a list, open or not, until the application plugs in
 * its own rule. An open list then waits for that rule rather than taking anyone's additions.
 */
final readonly class CuratorsOnlyPolicy implements ContributionPolicyInterface
{
    public function mayContribute(string $member, CuratedList $list): bool
    {
        return false;
    }
}
