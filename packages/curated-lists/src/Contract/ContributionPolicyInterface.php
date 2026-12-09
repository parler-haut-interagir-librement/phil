<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Contract;

use Phil\CuratedLists\CuratedList;

/**
 * Whether a member who does not curate an open list may add to it: the application's rule, read before each addition.
 * A trust level reached, an account older than a week, no member the owner blocked.
 */
interface ContributionPolicyInterface
{
    public function mayContribute(string $member, CuratedList $list): bool;
}
