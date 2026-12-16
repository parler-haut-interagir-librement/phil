<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Model;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;

/**
 * An election of a scope: its title and description, the seats it fills, the questions its candidates answer, its
 * schedule and its phase; once the primary or the ballot opens, the poll of phil/poll-bundle that holds it, and once
 * counted, the candidacies elected, in the order of their election. An election with no more candidates standing than
 * seats is acclaimed: its candidates are elected without a ballot.
 *
 * The revision is raised by every write of the store, which compares it with the one read: two writes that read the
 * same election cannot both succeed. The decisions recorded since the last write are written to the journal with the
 * next one, or not at all.
 */
final class Election
{
    private string $title;

    private ?string $description;

    private int $seats;

    /** @var list<string> */
    private array $questions;

    private ElectionPhase $phase = ElectionPhase::Draft;

    private ?string $pollId = null;

    private ?string $primaryPollId = null;

    private bool $primarySkipped = false;

    /** @var list<string> */
    private array $elected = [];

    private bool $acclaimed = false;

    private ?string $cancelReason = null;

    private DateTimeImmutable $updatedAt;

    private int $revision = 0;

    /** @var list<Decision> */
    private array $decisions = [];

    /**
     * @param list<string> $questions
     */
    public function __construct(
        private readonly string $id,
        private readonly string $scope,
        string $title,
        ?string $description,
        int $seats,
        private Schedule $schedule,
        array $questions,
        private readonly bool $anonymous,
        private string $createdBy,
        private readonly DateTimeImmutable $createdAt,
    ) {
        Identifier::id($id, 'election');
        Identifier::scope($scope);
        Identifier::member($createdBy);
        $this->title = Identifier::title($title);
        $this->description = Identifier::optionalText($description, 'The description of an election');
        $this->seats = Identifier::seats($seats);
        $this->questions = Identifier::questions($questions);
        $this->fits($this->seats, $schedule);
        $this->updatedAt = $createdAt;
    }

    /**
     * An election as the store kept it.
     *
     * @param list<string> $questions
     * @param list<string> $elected
     */
    public static function restore(
        string $id,
        string $scope,
        string $title,
        ?string $description,
        int $seats,
        Schedule $schedule,
        array $questions,
        bool $anonymous,
        string $createdBy,
        DateTimeImmutable $createdAt,
        ElectionPhase $phase,
        ?string $pollId,
        ?string $primaryPollId,
        bool $primarySkipped,
        array $elected,
        bool $acclaimed,
        ?string $cancelReason,
        DateTimeImmutable $updatedAt,
        int $revision,
    ): self {
        $election = new self($id, $scope, $title, $description, $seats, $schedule, $questions, $anonymous, $createdBy, $createdAt);
        $election->phase = $phase;
        $election->pollId = $pollId;
        $election->primaryPollId = $primaryPollId;
        $election->primarySkipped = $primarySkipped;
        $election->elected = $elected;
        $election->acclaimed = $acclaimed;
        $election->cancelReason = $cancelReason;
        $election->updatedAt = $updatedAt;
        $election->revision = $revision;

        return $election;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function scope(): string
    {
        return $this->scope;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function seats(): int
    {
        return $this->seats;
    }

    public function schedule(): Schedule
    {
        return $this->schedule;
    }

    /**
     * @return list<string>
     */
    public function questions(): array
    {
        return $this->questions;
    }

    /**
     * Whether the ballots are kept apart from their voters, each changed only by the receipt given with it.
     */
    public function isAnonymous(): bool
    {
        return $this->anonymous;
    }

    public function createdBy(): string
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function phase(): ElectionPhase
    {
        return $this->phase;
    }

    /**
     * The poll of phil/poll-bundle that holds the ballot, once it opened; `null` before, and for an acclaimed election.
     */
    public function pollId(): ?string
    {
        return $this->pollId;
    }

    /**
     * The poll of phil/poll-bundle that holds the primary, once it opened; `null` before, and when none was held.
     */
    public function primaryPollId(): ?string
    {
        return $this->primaryPollId;
    }

    /**
     * Whether the schedule held a primary that was not needed: no more candidates stood than it keeps finalists.
     */
    public function isPrimarySkipped(): bool
    {
        return $this->primarySkipped;
    }

    /**
     * The finalists the primary keeps.
     *
     * @throws ActionNotAllowed when the schedule holds no primary
     */
    public function finalists(): int
    {
        return $this->schedule->finalists ?? throw ActionNotAllowed::because('The schedule of this election holds no primary.');
    }

    /**
     * Whether the primary is the next step of the questionnaire: the schedule holds one, not skipped yet.
     */
    public function awaitsPrimary(): bool
    {
        return ElectionPhase::Questionnaire === $this->phase && $this->schedule->hasPrimary() && !$this->primarySkipped;
    }

    /**
     * The poll members vote in now, or voted in last: the primary while it is open, the ballot after.
     */
    public function currentPollId(): ?string
    {
        return ElectionPhase::Primary === $this->phase ? $this->primaryPollId : $this->pollId;
    }

    /**
     * The candidacies elected, in the order of their election: known to the scrutineers once acclaimed, to everyone
     * once published.
     *
     * @return list<string>
     */
    public function elected(): array
    {
        return $this->elected;
    }

    public function isAcclaimed(): bool
    {
        return $this->acclaimed;
    }

    public function cancelReason(): ?string
    {
        return $this->cancelReason;
    }

    public function revision(): int
    {
        return $this->revision;
    }

    /**
     * Called by the store once a write of this election succeeded.
     */
    public function revisionSaved(): void
    {
        ++$this->revision;
    }

    /**
     * Records a decision, written to the journal with the next write of the election.
     */
    public function record(Decision $decision): void
    {
        $this->decisions[] = $decision;
    }

    /**
     * The decisions recorded since the last write, in the order they were made.
     *
     * @return list<Decision>
     */
    public function pendingDecisions(): array
    {
        return $this->decisions;
    }

    /**
     * Called by the store once the decisions recorded were written with the election.
     */
    public function decisionsSaved(): void
    {
        $this->decisions = [];
    }

    /**
     * When the next phase begins by the schedule, `null` when no date ends this one.
     */
    public function nextPhaseAt(): ?DateTimeImmutable
    {
        return $this->schedule->endOf($this->phase, $this->primarySkipped);
    }

    /**
     * Whether the schedule moves the election to its next phase by this instant.
     */
    public function isDueAt(DateTimeImmutable $now): bool
    {
        $next = $this->nextPhaseAt();

        return $next instanceof DateTimeImmutable && $next <= $now;
    }

    /**
     * Changes what the election is, while it is a draft or announced.
     *
     * @param list<string> $questions
     *
     * @throws ActionNotAllowed when the nominations have opened
     */
    public function revise(string $title, ?string $description, int $seats, array $questions, DateTimeImmutable $now): void
    {
        $this->editable('revised');
        [$title, $description, $seats, $questions] = [
            Identifier::title($title),
            Identifier::optionalText($description, 'The description of an election'),
            Identifier::seats($seats),
            Identifier::questions($questions),
        ];
        $this->fits($seats, $this->schedule);
        [$this->title, $this->description, $this->seats, $this->questions] = [$title, $description, $seats, $questions];
        $this->updatedAt = $now;
    }

    /**
     * @throws ActionNotAllowed when the nominations have opened
     * @throws InvalidElection  when the primary keeps no more finalists than the seats
     */
    public function reschedule(Schedule $schedule, DateTimeImmutable $now): void
    {
        $this->editable('rescheduled');
        $this->fits($this->seats, $schedule);
        $this->schedule = $schedule;
        $this->updatedAt = $now;
    }

    /**
     * Makes a draft public: from now on, it follows its schedule.
     *
     * @throws ActionNotAllowed when it is not a draft
     */
    public function announce(DateTimeImmutable $now): void
    {
        $this->move(ElectionPhase::Draft, ElectionPhase::Scheduled, $now);
    }

    /**
     * @throws ActionNotAllowed when it is not announced
     */
    public function openNominations(DateTimeImmutable $now): void
    {
        $this->move(ElectionPhase::Scheduled, ElectionPhase::Nominations, $now);
    }

    /**
     * Closes the nominations: the candidates answer the questionnaire until the ballot opens.
     *
     * @throws ActionNotAllowed when the nominations are not open
     */
    public function closeNominations(DateTimeImmutable $now): void
    {
        $this->move(ElectionPhase::Nominations, ElectionPhase::Questionnaire, $now);
    }

    /**
     * Opens the primary held by this poll.
     *
     * @throws ActionNotAllowed when the questionnaire is not running, or the schedule holds no primary
     */
    public function openPrimary(string $pollId, DateTimeImmutable $now): void
    {
        $this->primaryAwaited();
        $this->move(ElectionPhase::Questionnaire, ElectionPhase::Primary, $now);
        $this->primaryPollId = $pollId;
    }

    /**
     * Skips the primary, there being no more candidates standing than it keeps finalists: the questionnaire runs until
     * the ballot opens.
     *
     * @throws ActionNotAllowed when the questionnaire is not running, or the schedule holds no primary
     */
    public function skipPrimary(DateTimeImmutable $now): void
    {
        $this->primaryAwaited();
        $this->primarySkipped = true;
        $this->updatedAt = $now;
    }

    /**
     * Opens the ballot held by this poll, after the questionnaire or the primary.
     *
     * @throws ActionNotAllowed when neither the questionnaire nor the primary is running
     */
    public function openVoting(string $pollId, DateTimeImmutable $now): void
    {
        $this->move($this->beforeBallot(), ElectionPhase::Voting, $now);
        $this->pollId = $pollId;
    }

    /**
     * Elects the candidates standing without a ballot, there being no more of them than seats; the scrutineers then
     * publish the result.
     *
     * @param list<string> $candidacyIds
     *
     * @throws ActionNotAllowed when neither the questionnaire nor the primary is running
     */
    public function acclaim(array $candidacyIds, DateTimeImmutable $now): void
    {
        $this->move($this->beforeBallot(), ElectionPhase::Counting, $now);
        $this->elected = $candidacyIds;
        $this->acclaimed = true;
    }

    /**
     * Closes the ballot: the scrutineers check the count before they publish it.
     *
     * @throws ActionNotAllowed when the ballot is not open
     */
    public function closeVoting(DateTimeImmutable $now): void
    {
        $this->move(ElectionPhase::Voting, ElectionPhase::Counting, $now);
    }

    /**
     * Publishes the result: the candidacies elected, in the order of their election.
     *
     * @param list<string> $candidacyIds
     *
     * @throws ActionNotAllowed when the ballot is not closed
     */
    public function publish(array $candidacyIds, DateTimeImmutable $now): void
    {
        $this->move(ElectionPhase::Counting, ElectionPhase::Published, $now);
        $this->elected = $candidacyIds;
    }

    /**
     * Cancels the election, with its public reason; its ballot, if it was open, is no longer anyone's.
     *
     * @throws ActionNotAllowed when the election is over
     */
    public function cancel(string $reason, DateTimeImmutable $now): void
    {
        if ($this->phase->isOver()) {
            throw ActionNotAllowed::because('An election that is over cannot be cancelled.');
        }

        $this->cancelReason = Identifier::text($reason, 'The reason of a cancellation');
        $this->phase = ElectionPhase::Cancelled;
        $this->updatedAt = $now;
    }

    /**
     * Marks a write of one of the candidacies, so that the store raises the revision of the election with it.
     */
    public function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }

    /**
     * Gives the elections an erased member created to another one.
     */
    public function reassign(string $member, string $replacement): bool
    {
        if ($this->createdBy !== $member) {
            return false;
        }

        $this->createdBy = Identifier::member($replacement);

        return true;
    }

    /**
     * @throws InvalidElection when the primary keeps no more finalists than the seats
     */
    private function fits(int $seats, Schedule $schedule): void
    {
        if (null !== $schedule->finalists && $schedule->finalists <= $seats) {
            throw InvalidElection::because(\sprintf('A primary keeps more finalists than the %d seats.', $seats));
        }
    }

    /**
     * @throws ActionNotAllowed
     */
    private function primaryAwaited(): void
    {
        if (!$this->awaitsPrimary()) {
            throw ActionNotAllowed::because('A primary is opened or skipped once, after the questionnaire its schedule holds.');
        }
    }

    /**
     * The phase the ballot opens from: the primary while it runs, the questionnaire otherwise.
     */
    private function beforeBallot(): ElectionPhase
    {
        return ElectionPhase::Primary === $this->phase ? ElectionPhase::Primary : ElectionPhase::Questionnaire;
    }

    private function editable(string $what): void
    {
        if (!$this->phase->isEditable()) {
            throw ActionNotAllowed::because(\sprintf('An election is %s only before its nominations open.', $what));
        }
    }

    private function move(ElectionPhase $from, ElectionPhase $to, DateTimeImmutable $now): void
    {
        if ($from !== $this->phase) {
            throw ActionNotAllowed::because(\sprintf('An election moves to "%s" from "%s", not from "%s".', $to->value, $from->value, $this->phase->value));
        }

        $this->phase = $to;
        $this->updatedAt = $now;
    }
}
