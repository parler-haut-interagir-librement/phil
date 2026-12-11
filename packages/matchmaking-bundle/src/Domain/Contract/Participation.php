<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Contract;

use Phil\Listings\MemberId;

/**
 * Whether a member may take part in matchmaking at all — search, post, respond, be introduced —, before any rule of
 * a single listing.
 */
interface Participation
{
    public function allows(MemberId $member): bool;
}
