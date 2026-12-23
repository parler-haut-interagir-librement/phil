<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\Poll\Exception\InvalidBallot;
use Phil\PollBundle\Application\CastVote;
use Phil\PollBundle\Application\Exception\NotFound;
use Phil\PollBundle\Application\Exception\VoteRefused;
use Phil\PollBundle\Application\Polls;
use Phil\PollBundle\Domain\Exception\AlreadyVoted;
use Phil\Resource\ResourceReference;

/**
 * What voters do while the primary or the ballot is open: in the primary, approve the candidates they want on the
 * ballot, the identifiers of their candidacies in any order; in the ballot, rank them in the order of preference; as
 * many as they wish either way. They change their ballot, and withdraw it when the election is not anonymous. The
 * ballots are kept by phil/poll-bundle: an anonymous ballot apart from its voter, changed only by the receipt given
 * with it, once. The policy is asked before every ballot. The service holds no state between calls.
 */
final readonly class Ballots
{
    public function __construct(
        private ElectionDesk $desk,
        private Polls $polls,
    ) {
    }

    /**
     * Casts the member's ballot: the candidacies approved in the primary, or ranked in the ballot, the preferred first.
     * For an anonymous election, the receipt that changes the ballot is returned, once. A member who sends the form again
     * is told that they voted, even once the ballot is closed or with other choices.
     *
     * @param list<string> $choices
     *
     * @throws ActionNotAllowed when neither the primary nor the ballot is open, or the policy refuses the member
     * @throws AlreadyVoted     when the member already voted
     * @throws InvalidBallot    when the choices name a candidacy not on the ballot, or one twice
     * @throws ElectionNotFound
     */
    public function vote(string $member, string $electionId, array $choices): CastVote
    {
        try {
            if ($this->hasVoted($member, $electionId)) {
                throw AlreadyVoted::in($electionId);
            }

            [$pollId, $voter] = $this->open($member, $electionId);

            return $this->polls->cast($pollId, $voter, $choices);
        } catch (VoteRefused|NotFound $exception) {
            throw ActionNotAllowed::because($exception->getMessage());
        }
    }

    /**
     * Changes the member's ballot: by its receipt when the election is anonymous, else the member's own ballot.
     *
     * @param list<string> $choices
     *
     * @throws ActionNotAllowed when neither the primary nor the ballot is open, the policy refuses the member, or no
     *                          ballot is found
     * @throws InvalidBallot    when the choices name a candidacy not on the ballot, or one twice
     * @throws ElectionNotFound
     */
    public function change(string $member, string $electionId, array $choices, ?string $receipt = null): void
    {
        [$pollId, $voter, $election] = $this->open($member, $electionId);

        try {
            if ($election->isAnonymous()) {
                $this->polls->changeWithReceipt($pollId, $voter, $receipt ?? '', $choices);
            } else {
                $this->polls->change($pollId, $voter, $choices);
            }
        } catch (VoteRefused|NotFound $exception) {
            throw ActionNotAllowed::because($exception->getMessage());
        }
    }

    /**
     * Withdraws the member's ballot from an election that is not anonymous; they may vote again.
     *
     * @throws ActionNotAllowed when neither the primary nor the ballot is open, the election is anonymous, the policy
     *                          refuses the member, or they did not vote
     * @throws ElectionNotFound
     */
    public function withdraw(string $member, string $electionId): void
    {
        [$pollId, $voter] = $this->open($member, $electionId);

        try {
            $this->polls->withdraw($pollId, $voter);
        } catch (VoteRefused|NotFound $exception) {
            throw ActionNotAllowed::because($exception->getMessage());
        }
    }

    /**
     * Whether the member voted in the primary while it is open, in the ballot after, anonymous or not.
     *
     * @throws ElectionNotFound
     */
    public function hasVoted(string $member, string $electionId): bool
    {
        $pollId = $this->desk->election($electionId)->currentPollId();

        return null !== $pollId && $this->polls->hasVoted($pollId, $this->desk->voter(Identifier::member($member)));
    }

    /**
     * The number of ballots cast in the primary while it is open, in the ballot after.
     *
     * @throws ElectionNotFound
     */
    public function turnout(string $electionId): int
    {
        $pollId = $this->desk->election($electionId)->currentPollId();

        return null === $pollId ? 0 : $this->polls->turnout($pollId);
    }

    /**
     * @return array{string, ResourceReference, Election}
     *
     * @throws ActionNotAllowed|ElectionNotFound
     */
    private function open(string $member, string $electionId): array
    {
        $member = Identifier::member($member);
        $election = $this->desk->election($electionId);
        $pollId = $election->currentPollId();

        if (!\in_array($election->phase(), [ElectionPhase::Primary, ElectionPhase::Voting], true) || null === $pollId) {
            throw ActionNotAllowed::because('Neither the primary nor the ballot of this election is open.');
        }

        if (!$this->desk->policy->mayVote($member, $election)) {
            throw ActionNotAllowed::because('You may not vote in this election.');
        }

        return [$pollId, $this->desk->voter($member), $election];
    }
}
