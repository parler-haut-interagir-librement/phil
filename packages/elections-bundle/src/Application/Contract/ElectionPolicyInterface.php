<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application\Contract;

use Phil\ElectionsBundle\Domain\Model\Election;

/**
 * Who does what in the elections of the application: its roles, its reputation thresholds and its memberships decide;
 * the bundle only asks. Whatever the policy answers, a member who stood in an election neither manages nor scrutinizes
 * it.
 */
interface ElectionPolicyInterface
{
    /**
     * Whether the member creates, prepares, cancels and deletes the elections of a scope, and disqualifies their
     * candidates.
     */
    public function mayManage(string $member, string $scope): bool;

    /**
     * Whether the member may stand in the election: the threshold to be a candidate.
     */
    public function mayStand(string $member, Election $election): bool;

    /**
     * Whether the member may vote in the election: the threshold to vote.
     */
    public function mayVote(string $member, Election $election): bool;

    /**
     * Whether the member sees the count of the election once its ballot closes, before anyone else, and publishes it.
     */
    public function mayScrutinize(string $member, Election $election): bool;
}
