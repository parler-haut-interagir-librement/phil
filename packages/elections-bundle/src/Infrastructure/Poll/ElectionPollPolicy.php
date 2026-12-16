<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Infrastructure\Poll;

use Override;
use Phil\ElectionsBundle\Application\ElectionDesk;
use Phil\ElectionsBundle\Application\ElectionPolls;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\PollBundle\Application\Contract\PollPolicy;
use Phil\PollBundle\Domain\Model\Poll;
use Phil\Resource\ResourceReference;

/**
 * Decorates the policy of phil/poll-bundle for the polls of the elections: such a poll is created and managed by its
 * election alone, so that nobody closes it, deletes it or reads its count through the poll bundle, and a member votes
 * in it while it is the primary or the ballot open and the election policy lets them. Every other poll is left to the
 * policy decorated.
 */
final readonly class ElectionPollPolicy implements PollPolicy
{
    public function __construct(
        private PollPolicy $inner,
        private ElectionDesk $desk,
    ) {
    }

    #[Override]
    public function mayCreate(ResourceReference $actor, ?ResourceReference $subject): bool
    {
        if (null === ElectionPolls::electionOf($subject)) {
            return $this->inner->mayCreate($actor, $subject);
        }

        return $subject instanceof ResourceReference && $actor->equals($subject);
    }

    #[Override]
    public function mayVote(Poll $poll, ResourceReference $voter): bool
    {
        $electionId = ElectionPolls::electionOf($poll->subject());

        if (null === $electionId) {
            return $this->inner->mayVote($poll, $voter);
        }

        $election = $this->desk->repository->find($electionId);
        $member = $this->desk->memberOf($voter);

        return $election instanceof Election
            && null !== $member
            && \in_array($election->phase(), [ElectionPhase::Primary, ElectionPhase::Voting], true)
            && $election->currentPollId() === $poll->id
            && $this->desk->policy->mayVote($member, $election);
    }

    #[Override]
    public function mayManage(Poll $poll, ?ResourceReference $actor): bool
    {
        $subject = $poll->subject();

        if (null === ElectionPolls::electionOf($subject)) {
            return $this->inner->mayManage($poll, $actor);
        }

        return $actor instanceof ResourceReference && $subject instanceof ResourceReference && $actor->equals($subject);
    }
}
