<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\Contract;

/**
 * Whom a member is not to share a car with, because one of the two blocked the other. The rides of these people are not
 * shown to the member, and nothing says why.
 */
interface MemberMeetings
{
    /**
     * @param list<string> $others
     *
     * @return list<string> those of the others the member is kept apart from
     */
    public function keptApart(string $member, array $others): array;
}
