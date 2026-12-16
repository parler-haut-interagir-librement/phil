<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\Poll\Result;
use Phil\PollBundle\Application\Polls;
use Phil\PollBundle\Domain\Counting\Election as Count;

/**
 * What the pages of an election read: the elections of a scope, an election, its candidacies, its primary or its
 * ballot in the order drawn by lot, the count of its primary, its count with every round, its result and its journal.
 * A draft is seen by its managers only; the count of the primary by everyone once the primary closes; the count of the
 * ballot by the scrutineers once the ballot closes, by everyone once published; the members who decided, by the
 * managers and the scrutineers, the others seeing their role. `null` stands for someone not signed in.
 */
final readonly class ElectionPages
{
    public function __construct(
        private ElectionDesk $desk,
        private Polls $polls,
    ) {
    }

    /**
     * The elections of a scope the viewer may see, the latest created first.
     *
     * @return list<Election>
     */
    public function ofScope(string $scope, ?string $viewer, int $limit = 20, int $offset = 0): array
    {
        Identifier::page($limit, $offset);
        $manager = null !== $viewer && $this->desk->policy->mayManage(Identifier::member($viewer), Identifier::scope($scope));

        return array_values(array_filter(
            $this->desk->repository->ofScope(Identifier::scope($scope), $limit, $offset),
            static fn (Election $election): bool => $manager || ElectionPhase::Draft !== $election->phase(),
        ));
    }

    /**
     * @throws ElectionNotFound when there is none, or it is a draft the viewer does not manage
     */
    public function election(string $electionId, ?string $viewer): Election
    {
        $election = $this->desk->election($electionId);

        if (ElectionPhase::Draft === $election->phase() && (null === $viewer || !$this->desk->manages(Identifier::member($viewer), $election))) {
            throw ElectionNotFound::withId($electionId);
        }

        return $election;
    }

    /**
     * The candidacies of the election, standing, withdrawn or disqualified with their reason, the earliest submitted
     * first.
     *
     * @return list<Candidacy>
     *
     * @throws ElectionNotFound
     */
    public function candidacies(string $electionId, ?string $viewer): array
    {
        return $this->desk->repository->candidacies($this->election($electionId, $viewer)->id());
    }

    /**
     * The candidacy of the member in the election, `null` when they did not stand.
     *
     * @throws ElectionNotFound
     */
    public function candidacyOf(string $electionId, string $member): ?Candidacy
    {
        return $this->desk->repository->candidacyOf($this->desk->election($electionId)->id(), Identifier::member($member));
    }

    /**
     * The candidacies on the primary while it is open, on the ballot after, in its order, drawn by lot when it opened;
     * empty before, and for an election acclaimed without a primary.
     *
     * @return list<Candidacy>
     *
     * @throws ElectionNotFound
     */
    public function ballot(string $electionId): array
    {
        $election = $this->desk->election($electionId);
        $pollId = $election->currentPollId();

        if (null === $pollId) {
            return [];
        }

        $byId = [];

        foreach ($this->desk->repository->candidacies($election->id()) as $candidacy) {
            $byId[$candidacy->id()] = $candidacy;
        }

        $ballot = [];

        foreach ($this->polls->get($pollId)->options() as $option) {
            if (isset($byId[$option->id])) {
                $ballot[] = $byId[$option->id];
            }
        }

        return $ballot;
    }

    /**
     * Whether the viewer may see the count now: the scrutineers once the ballot is closed, everyone once the result is
     * published.
     */
    public function maySeeCount(Election $election, ?string $viewer): bool
    {
        return match ($election->phase()) {
            ElectionPhase::Published => true,
            ElectionPhase::Counting => null !== $viewer && $this->desk->scrutinizes(Identifier::member($viewer), $election),
            default => false,
        };
    }

    /**
     * The count of the ballot by the single transferable vote, with every round as phil/poll-bundle publishes it, so
     * that anyone holding the ballots replays it; `null` for an acclaimed election, counted without a ballot.
     *
     * @throws ActionNotAllowed when the count is not the viewer's to see yet
     * @throws ElectionNotFound
     */
    public function count(string $electionId, ?string $viewer): ?Count
    {
        $election = $this->desk->election($electionId);

        if (!$this->maySeeCount($election, $viewer)) {
            throw ActionNotAllowed::because('The count of this election is not yours to see yet.');
        }

        $pollId = $election->pollId();

        return null === $pollId ? null : $this->polls->election($pollId);
    }

    /**
     * The count of the primary, every candidate's approvals and place, seen by everyone once the primary closed: the
     * finalists it kept are those placed no lower than its finalists; `null` when no primary was held.
     *
     * @throws ActionNotAllowed when the primary is still open, or the election was cancelled
     * @throws ElectionNotFound
     */
    public function primaryCount(string $electionId, ?string $viewer): ?Result
    {
        $election = $this->election($electionId, $viewer);
        $pollId = $election->primaryPollId();

        if (null === $pollId) {
            return null;
        }

        if (!\in_array($election->phase(), [ElectionPhase::Voting, ElectionPhase::Counting, ElectionPhase::Published], true)) {
            throw ActionNotAllowed::because('The count of the primary is seen once the primary closes.');
        }

        return $this->polls->results($pollId);
    }

    /**
     * The journal of the election, the earliest decision first: what was decided, when, in what role, about which
     * candidacy and with which public reason; by which member for its managers and scrutineers only.
     *
     * @return list<Decision>
     *
     * @throws ElectionNotFound when there is none, or it is a draft the viewer does not manage
     */
    public function decisions(string $electionId, ?string $viewer): array
    {
        $election = $this->election($electionId, $viewer);
        $decisions = $this->desk->repository->decisions($election->id());

        if (null !== $viewer && ($this->desk->manages(Identifier::member($viewer), $election) || $this->desk->scrutinizes(Identifier::member($viewer), $election))) {
            return $decisions;
        }

        return array_map(static fn (Decision $decision): Decision => $decision->withoutActor(), $decisions);
    }

    /**
     * The candidacies elected, in the order of their election, once the result is published; empty before.
     *
     * @return list<Candidacy>
     *
     * @throws ElectionNotFound
     */
    public function elected(string $electionId): array
    {
        $election = $this->desk->election($electionId);

        if (ElectionPhase::Published !== $election->phase()) {
            return [];
        }

        $elected = [];

        foreach ($election->elected() as $candidacyId) {
            $candidacy = $this->desk->repository->candidacy($candidacyId);

            if ($candidacy instanceof Candidacy) {
                $elected[] = $candidacy;
            }
        }

        return $elected;
    }

    /**
     * Whether the member manages the election: the policy says so, and they never stood in it.
     *
     * @throws ElectionNotFound
     */
    public function manages(string $member, string $electionId): bool
    {
        return $this->desk->manages(Identifier::member($member), $this->desk->election($electionId));
    }
}
