<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Contract;

use Phil\Listings\MemberId;

/**
 * Whether a member chose to show how long they take to answer applications; the application keeps the choice, off
 * until the member turns it on.
 */
interface ResponseTimeOptIns
{
    public function showsResponseTime(MemberId $member): bool;
}
