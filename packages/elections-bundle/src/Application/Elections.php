<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Event\ElectionCancelled;
use Phil\ElectionsBundle\Domain\Event\ElectionCreated;
use Phil\ElectionsBundle\Domain\Event\ElectionDeleted;
use Phil\ElectionsBundle\Domain\Event\ElectionPhaseChanged;
use Phil\ElectionsBundle\Domain\Event\ElectionPublished;
use Phil\ElectionsBundle\Domain\Event\ElectionRevised;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\ElectionChanged;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;
use Phil\PollBundle\Application\Exception\NotFound;
use Phil\PollBundle\Application\Polls;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * What the managers of a scope do with its elections: create them as drafts, revise and reschedule them, announce
 * them, cancel and delete them; and what the scrutineers do once the ballot closes: publish the result. A member who
 * stood in an election does neither, whatever the policy says. Each decision is written to the journal of the
 * election with it. The service holds no state between calls.
 */
final readonly class Elections
{
    public function __construct(
        private ElectionDesk $desk,
        private Polls $polls,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Creates an election as a draft, which only its managers see until it is announced. A manager of the scope.
     *
     * @param Schedule     $schedule  its dates, and its primary if it holds one
     * @param list<string> $questions the questionnaire its candidates answer, at most 10 questions
     *
     * @throws ActionNotAllowed when the member does not manage the scope
     * @throws InvalidElection  when a value breaks its rules, or the primary keeps no more finalists than the seats
     */
    public function create(string $member, string $scope, string $title, int $seats, Schedule $schedule, ?string $description = null, array $questions = [], bool $anonymous = true): Election
    {
        $member = Identifier::member($member);
        $scope = Identifier::scope($scope);

        if (!$this->desk->policy->mayManage($member, $scope)) {
            throw ActionNotAllowed::because('Only a manager of the scope creates an election.');
        }

        $now = $this->clock->now();
        $election = new Election(new Ulid()->toBase32(), $scope, $title, $description, $seats, $schedule, $questions, $anonymous, $member, $now);
        $election->record(Decision::byManager(DecisionKind::Created, $member, $now));

        $this->desk->repository->insert($election);
        $this->events?->dispatch(new ElectionCreated($election->id(), $scope));

        return $election;
    }

    /**
     * Changes the title, the description, the seats and the questions, before the nominations open. A manager.
     *
     * @param list<string> $questions
     *
     * @throws ActionNotAllowed|ElectionChanged|ElectionNotFound|InvalidElection
     */
    public function revise(string $member, string $electionId, string $title, int $seats, ?string $description = null, array $questions = []): Election
    {
        [$member, $election] = $this->managed($member, $electionId, 'revises an election');
        $now = $this->clock->now();
        $election->revise($title, $description, $seats, $questions, $now);
        $election->record(Decision::byManager(DecisionKind::Revised, $member, $now));

        $this->desk->save($election);
        $this->events?->dispatch(new ElectionRevised($election->id()));

        return $election;
    }

    /**
     * Gives the election another schedule, before the nominations open. A manager.
     *
     * @throws ActionNotAllowed|ElectionChanged|ElectionNotFound|InvalidElection
     */
    public function reschedule(string $member, string $electionId, Schedule $schedule): Election
    {
        [$member, $election] = $this->managed($member, $electionId, 'reschedules an election');
        $now = $this->clock->now();
        $election->reschedule($schedule, $now);
        $election->record(Decision::byManager(DecisionKind::Rescheduled, $member, $now));

        $this->desk->save($election);
        $this->events?->dispatch(new ElectionRevised($election->id()));

        return $election;
    }

    /**
     * Makes a draft public; from now on it follows its schedule, which the cycle applies. A manager.
     *
     * @throws ActionNotAllowed|ElectionChanged|ElectionNotFound
     */
    public function announce(string $member, string $electionId): Election
    {
        [$member, $election] = $this->managed($member, $electionId, 'announces an election');
        $now = $this->clock->now();
        $election->announce($now);
        $election->record(Decision::byManager(DecisionKind::Announced, $member, $now));

        $this->desk->save($election);
        $this->events?->dispatch(new ElectionPhaseChanged($election->id(), ElectionPhase::Draft->value, ElectionPhase::Scheduled->value));

        return $election;
    }

    /**
     * Cancels the election with a public reason, before its result is published; its primary and its ballot, if they
     * were open, are deleted with the ballots cast. A manager.
     *
     * @throws ActionNotAllowed|ElectionChanged|ElectionNotFound|InvalidElection
     */
    public function cancel(string $member, string $electionId, string $reason): Election
    {
        [$member, $election] = $this->managed($member, $electionId, 'cancels an election');
        $now = $this->clock->now();
        $election->cancel($reason, $now);
        $election->record(Decision::byManager(DecisionKind::Cancelled, $member, $now, note: $election->cancelReason()));

        $this->desk->save($election);
        $this->deletePoll($election);
        $this->events?->dispatch(new ElectionCancelled($election->id()));

        return $election;
    }

    /**
     * Deletes a draft, an announced election, or one that is over, with its candidacies, its journal, its primary and
     * its ballot. A manager.
     *
     * @throws ActionNotAllowed when the member does not manage it, or its nominations or its ballot are under way
     * @throws ElectionNotFound
     */
    public function delete(string $member, string $electionId): void
    {
        [, $election] = $this->managed($member, $electionId, 'deletes an election');

        if (!$election->phase()->isEditable() && !$election->phase()->isOver()) {
            throw ActionNotAllowed::because('An election under way is cancelled before it is deleted.');
        }

        $this->desk->repository->remove($election);
        $this->deletePoll($election);
        $this->events?->dispatch(new ElectionDeleted($election->id(), $election->scope()));
    }

    /**
     * Publishes the result once the ballot is closed: the candidacies elected, in the order of their election, as the
     * single transferable vote of phil/poll-bundle counts them, or those acclaimed. A scrutineer.
     *
     * @throws ActionNotAllowed                 when the member does not scrutinize the election, or its ballot is not closed
     * @throws ElectionChanged|ElectionNotFound
     */
    public function publish(string $member, string $electionId): Election
    {
        $member = Identifier::member($member);
        $election = $this->desk->election($electionId);
        $this->desk->scrutineer($member, $election, 'publishes its result');

        if (ElectionPhase::Counting !== $election->phase()) {
            throw ActionNotAllowed::because('The result of an election is published once its ballot is closed.');
        }

        $pollId = $election->pollId();
        $elected = null === $pollId ? $election->elected() : $this->polls->election($pollId)->elected;
        $now = $this->clock->now();
        $election->publish($elected, $now);
        $election->record(Decision::byScrutineer(DecisionKind::Published, $member, $now));

        $this->desk->save($election);
        $this->events?->dispatch(new ElectionPublished($election->id(), $elected));

        return $election;
    }

    /**
     * The member, read strictly, and the election they manage.
     *
     * @return array{string, Election}
     *
     * @throws ActionNotAllowed|ElectionNotFound
     */
    private function managed(string $member, string $electionId, string $what): array
    {
        $member = Identifier::member($member);
        $election = $this->desk->election($electionId);
        $this->desk->manager($member, $election, $what);

        return [$member, $election];
    }

    private function deletePoll(Election $election): void
    {
        foreach (array_filter([$election->primaryPollId(), $election->pollId()], static fn (?string $pollId): bool => null !== $pollId) as $pollId) {
            try {
                $this->polls->delete($pollId, ElectionPolls::reference($election->id()));
            } catch (NotFound) {
                // Deleted already: what was asked is done.
            }
        }
    }
}
