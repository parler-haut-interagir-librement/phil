<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Application\Contract;

/**
 * What the measures the members take against one another — blocks, ignores, mutes — let through between two members. A
 * refusal is never explained to the one refused, who would learn that a measure exists.
 */
interface MemberInteractions
{
    /**
     * Whether the member may follow the other, or ask them for a mutual relationship.
     */
    public function mayFollow(string $member, string $other): bool;

    /**
     * The recipients to notify of what the actor did, in the order given.
     *
     * @param list<string> $recipients 1,000 at most
     *
     * @return list<string>
     */
    public function toNotify(string $actor, array $recipients): array;
}
