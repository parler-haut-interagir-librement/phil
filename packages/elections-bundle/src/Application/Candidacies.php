<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Event\CandidacyDisqualified;
use Phil\ElectionsBundle\Domain\Event\CandidacyRevised;
use Phil\ElectionsBundle\Domain\Event\CandidacySubmitted;
use Phil\ElectionsBundle\Domain\Event\CandidacyWithdrawn;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\CandidacyNotFound;
use Phil\ElectionsBundle\Domain\Exception\ElectionChanged;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * What members do with their candidacies: stand while the nominations are open, revise the candidacy and answer the
 * questionnaire until the primary or the ballot opens, withdraw it until then; and what a manager does: disqualify a
 * candidacy, with a public reason written to the journal, until then. Each write goes with a write of its election, so
 * that a candidacy racing the opening of the ballot is either on it or refused. The service holds no state between
 * calls.
 */
final readonly class Candidacies
{
    public function __construct(
        private ElectionDesk $desk,
        private ClockInterface $clock,
        private int $maxCandidacies = Identifier::MAX_CANDIDACIES,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Stands for the seats of the election, under a name shown on the ballot, with a statement. Once per election.
     *
     * @throws ActionNotAllowed                 when the nominations are not open, the policy refuses the member, the member already
     *                                          stood, or the election holds its most candidacies
     * @throws InvalidElection                  when the name or the statement breaks its rules
     * @throws ElectionChanged|ElectionNotFound
     */
    public function stand(string $member, string $electionId, string $name, ?string $statement = null): Candidacy
    {
        $member = Identifier::member($member);
        $election = $this->desk->election($electionId);

        if (ElectionPhase::Nominations !== $election->phase()) {
            throw ActionNotAllowed::because('A member stands while the nominations are open.');
        }

        if (!$this->desk->policy->mayStand($member, $election)) {
            throw ActionNotAllowed::because('You may not stand in this election.');
        }

        if ($this->desk->repository->candidacyOf($election->id(), $member) instanceof Candidacy) {
            throw ActionNotAllowed::because('A member stands once in an election.');
        }

        if (\count($this->desk->repository->candidacies($election->id())) >= $this->maxCandidacies) {
            throw ActionNotAllowed::because(\sprintf('An election holds at most %d candidacies.', $this->maxCandidacies));
        }

        $now = $this->clock->now();
        $candidacy = new Candidacy(new Ulid()->toBase32(), $election->id(), $member, $name, $statement, $now);
        $election->touch($now);

        if (!$this->desk->repository->addCandidacy($election, $candidacy)) {
            throw ElectionChanged::withId($election->id());
        }

        $this->events?->dispatch(new CandidacySubmitted($election->id(), $candidacy->id()));

        return $candidacy;
    }

    /**
     * Changes the name and the statement of the member's own candidacy, until the ballot opens.
     *
     * @throws ActionNotAllowed|CandidacyNotFound|ElectionChanged|InvalidElection
     */
    public function revise(string $member, string $candidacyId, string $name, ?string $statement = null): Candidacy
    {
        [$election, $candidacy] = $this->own($member, $candidacyId, 'revises');
        $candidacy->revise($name, $statement, $this->clock->now());
        $this->save($election, $candidacy);
        $this->events?->dispatch(new CandidacyRevised($election->id(), $candidacy->id()));

        return $candidacy;
    }

    /**
     * Answers the questionnaire of the election, by the position of each question from 0, until the ballot opens; the
     * answers given replace those given before.
     *
     * @param array<mixed> $answers
     *
     * @throws ActionNotAllowed|CandidacyNotFound|ElectionChanged|InvalidElection
     */
    public function answer(string $member, string $candidacyId, array $answers): Candidacy
    {
        [$election, $candidacy] = $this->own($member, $candidacyId, 'answers');
        $candidacy->answer($answers, \count($election->questions()), $this->clock->now());
        $this->save($election, $candidacy);
        $this->events?->dispatch(new CandidacyRevised($election->id(), $candidacy->id()));

        return $candidacy;
    }

    /**
     * Withdraws the member's own candidacy, until the ballot opens. A withdrawn candidacy stays on the record, and its
     * member does not stand again in the election.
     *
     * @throws ActionNotAllowed|CandidacyNotFound|ElectionChanged
     */
    public function withdraw(string $member, string $candidacyId): Candidacy
    {
        [$election, $candidacy] = $this->own($member, $candidacyId, 'withdraws');
        $candidacy->withdraw($this->clock->now());
        $this->save($election, $candidacy);
        $this->events?->dispatch(new CandidacyWithdrawn($election->id(), $candidacy->id()));

        return $candidacy;
    }

    /**
     * Disqualifies a candidacy, with a reason shown to everyone, until the ballot opens. A manager.
     *
     * @throws ActionNotAllowed|CandidacyNotFound|ElectionChanged|InvalidElection
     */
    public function disqualify(string $member, string $candidacyId, string $reason): Candidacy
    {
        $member = Identifier::member($member);
        $candidacy = $this->desk->candidacy($candidacyId);
        $election = $this->open($candidacy, 'disqualified');
        $this->desk->manager($member, $election, 'disqualifies a candidacy');
        $now = $this->clock->now();
        $candidacy->disqualify($reason, $now);
        $election->record(Decision::byManager(DecisionKind::Disqualified, $member, $now, $candidacy->id(), $candidacy->reason()));
        $this->save($election, $candidacy);
        $this->events?->dispatch(new CandidacyDisqualified($election->id(), $candidacy->id()));

        return $candidacy;
    }

    /**
     * @return array{Election, Candidacy}
     *
     * @throws ActionNotAllowed|CandidacyNotFound
     */
    private function own(string $member, string $candidacyId, string $what): array
    {
        $member = Identifier::member($member);
        $candidacy = $this->desk->candidacy($candidacyId);

        if ($candidacy->member() !== $member) {
            throw ActionNotAllowed::because(\sprintf('Only its candidate %s a candidacy.', $what));
        }

        return [$this->open($candidacy, 'changed'), $candidacy];
    }

    /**
     * @throws ActionNotAllowed|ElectionNotFound
     */
    private function open(Candidacy $candidacy, string $what): Election
    {
        $election = $this->desk->election($candidacy->electionId());

        if (!$election->phase()->keepsCandidaciesOpen()) {
            throw ActionNotAllowed::because(\sprintf('A candidacy is %s only until the primary or the ballot opens.', $what));
        }

        return $election;
    }

    /**
     * @throws ElectionChanged
     */
    private function save(Election $election, Candidacy $candidacy): void
    {
        $election->touch($this->clock->now());
        $this->desk->save($election, $candidacy);
    }
}
