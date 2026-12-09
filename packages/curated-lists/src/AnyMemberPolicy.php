<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use Phil\CuratedLists\Contract\ContributionPolicyInterface;

/**
 * A contribution policy that lets any member add to an open list: one the application plugs in on purpose, the default
 * being `CuratorsOnlyPolicy`.
 */
final readonly class AnyMemberPolicy implements ContributionPolicyInterface
{
    public function mayContribute(string $member, CuratedList $list): bool
    {
        return true;
    }
}
