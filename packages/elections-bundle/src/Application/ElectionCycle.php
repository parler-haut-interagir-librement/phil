<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use DateTimeImmutable;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Event\ElectionPhaseChanged;
use Phil\ElectionsBundle\Domain\Exception\ElectionChanged;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\Poll\BallotKind;
use Phil\Poll\Counting\ChoiceCount;
use Phil\PollBundle\Application\Exception\NotFound;
use Phil\PollBundle\Application\PollDraft;
use Phil\PollBundle\Application\Polls;
use Phil\PollBundle\Domain\Counting\MeekStv;
use Phil\PollBundle\Domain\Model\Poll;
use Phil\PollBundle\Domain\Status\ResultsVisibility;
use Phil\PollBundle\Domain\ValueObject\PollOption;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Random\Randomizer;
use Throwable;

/**
 * Moves the elections along their schedule: the nominations open, then close; the primary opens, then closes; the
 * ballot opens, then closes. Every move is written conditional on the election read, with its line in the journal, so
 * that two workers running the cycle at once move an election once.
 *
 * When the primary opens, the candidates standing become the options of a poll of phil/poll-bundle where the members
 * approve as many as they wish; it is held only when more candidates stand than it keeps finalists, and skipped
 * otherwise. When it closes, the finalists approved most stay, with all those tied for the last place; the others are
 * eliminated in the same write that opens the ballot.
 *
 * When the ballot opens, the candidates standing become the options of a poll counted by the single transferable vote
 * over the seats, closing by itself at the end of the schedule; they are declared in an order drawn by lot, which is
 * the order of the ballot and the last resort of a tie. With no more candidates standing than seats, they are
 * acclaimed without a ballot. Both polls are about the election and managed by it alone; their results are shown to no
 * one through the poll bundle.
 */
final readonly class ElectionCycle
{
    /** The elections one run moves at most. */
    public const int MAX_RUN = 200;

    /** The elections one run moves when no limit is given. */
    public const int DEFAULT_RUN = 50;

    public function __construct(
        private ElectionDesk $desk,
        private Polls $polls,
        private ClockInterface $clock,
        private Randomizer $randomizer = new Randomizer(),
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Moves the election to the phase its schedule gives it now, through every phase whose date has passed.
     *
     * @throws ElectionChanged  when another write changed the election meanwhile; nothing of this move was written
     * @throws ElectionNotFound
     */
    public function advance(string $electionId): Election
    {
        $election = $this->desk->election($electionId);
        $now = $this->clock->now();

        while ($election->isDueAt($now)) {
            $from = $election->phase();
            $this->step($election);

            if ($from !== $election->phase()) {
                $this->events?->dispatch(new ElectionPhaseChanged($election->id(), $from->value, $election->phase()->value));
            }
        }

        return $election;
    }

    /**
     * Moves every election whose next phase is due, the most overdue first; an election another worker moves at the
     * same time is left to it. Returns how many were moved.
     */
    public function run(int $limit = self::DEFAULT_RUN): int
    {
        $limit = max(1, min($limit, self::MAX_RUN));
        $moved = 0;

        foreach ($this->desk->repository->due($this->clock->now(), $limit) as $election) {
            try {
                $this->advance($election->id());
                ++$moved;
            } catch (ElectionChanged|ElectionNotFound) {
                continue;
            }
        }

        return $moved;
    }

    /**
     * @throws ElectionChanged
     */
    private function step(Election $election): void
    {
        $now = $this->clock->now();

        match ($election->phase()) {
            ElectionPhase::Scheduled => $this->move($election, $election->openNominations(...), DecisionKind::NominationsOpened, $now),
            ElectionPhase::Nominations => $this->move($election, $election->closeNominations(...), DecisionKind::NominationsClosed, $now),
            ElectionPhase::Questionnaire => $election->awaitsPrimary() ? $this->openPrimary($election, $now) : $this->openBallot($election, $this->standing($election), [], $now),
            ElectionPhase::Primary => $this->closePrimary($election, $now),
            default => $this->move($election, $election->closeVoting(...), DecisionKind::BallotClosed, $now),
        };
    }

    /**
     * @param callable(DateTimeImmutable): void $move
     *
     * @throws ElectionChanged
     */
    private function move(Election $election, callable $move, DecisionKind $decision, DateTimeImmutable $now): void
    {
        $move($now);
        $election->record(Decision::bySchedule($decision, $now));
        $this->desk->save($election);
    }

    /**
     * @throws ElectionChanged
     */
    private function openPrimary(Election $election, DateTimeImmutable $now): void
    {
        $standing = $this->standing($election);

        if (\count($standing) <= $election->finalists()) {
            $election->skipPrimary($now);
            $election->record(Decision::bySchedule(DecisionKind::PrimarySkipped, $now));
            $this->desk->save($election);

            return;
        }

        $this->withPoll($election, new PollDraft(
            $election->title(),
            $this->options($standing),
            BallotKind::Multiple,
            counting: ChoiceCount::NAME,
            anonymous: $election->isAnonymous(),
            results: ResultsVisibility::Managers,
            subject: ElectionPolls::reference($election->id()),
            closesAt: $election->schedule()->votingOpensAt,
        ), function (Poll $poll) use ($election, $now): void {
            $election->openPrimary($poll->id, $now);
            $election->record(Decision::bySchedule(DecisionKind::PrimaryOpened, $now));

            $this->desk->save($election);
        });
    }

    /**
     * Keeps the finalists the primary approved most, all those tied for the last place with them, and opens the
     * ballot with them; the others are eliminated in the same write.
     *
     * @throws ElectionChanged
     */
    private function closePrimary(Election $election, DateTimeImmutable $now): void
    {
        $finalists = $election->finalists();
        $kept = [];

        foreach ($this->polls->results($election->currentPollId() ?? '')->standings as $standing) {
            if ($standing->place <= $finalists) {
                $kept[] = $standing->option;
            }
        }

        [$standing, $eliminated] = [[], []];

        foreach ($this->standing($election) as $candidacy) {
            if (\in_array($candidacy->id(), $kept, true)) {
                $standing[] = $candidacy;

                continue;
            }

            $candidacy->eliminate($now);
            $election->record(Decision::bySchedule(DecisionKind::Eliminated, $now, $candidacy->id()));
            $eliminated[] = $candidacy;
        }

        $this->openBallot($election, $standing, $eliminated, $now);
    }

    /**
     * @param list<Candidacy> $standing   the candidates on the ballot
     * @param list<Candidacy> $eliminated the candidacies the primary eliminated, written with the election
     *
     * @throws ElectionChanged
     */
    private function openBallot(Election $election, array $standing, array $eliminated, DateTimeImmutable $now): void
    {
        if (\count($standing) <= $election->seats()) {
            $election->acclaim(array_map(static fn (Candidacy $candidacy): string => $candidacy->id(), $standing), $now);
            $election->record(Decision::bySchedule(DecisionKind::Acclaimed, $now));
            $this->desk->save($election, ...$eliminated);

            return;
        }

        $this->withPoll($election, new PollDraft(
            $election->title(),
            $this->options($standing),
            BallotKind::Ranked,
            counting: MeekStv::NAME,
            anonymous: $election->isAnonymous(),
            results: ResultsVisibility::Managers,
            subject: ElectionPolls::reference($election->id()),
            closesAt: $election->schedule()->votingClosesAt,
            seats: $election->seats(),
        ), function (Poll $poll) use ($election, $eliminated, $now): void {
            $election->openVoting($poll->id, $now);
            $election->record(Decision::bySchedule(DecisionKind::BallotOpened, $now));

            $this->desk->save($election, ...$eliminated);
        });
    }

    /**
     * Creates the poll, then writes the election that holds it; the poll is deleted when the write fails.
     *
     * @param callable(Poll): void $open
     *
     * @throws ElectionChanged
     */
    private function withPoll(Election $election, PollDraft $draft, callable $open): void
    {
        $reference = ElectionPolls::reference($election->id());
        $poll = $this->polls->create($draft, $reference);

        try {
            $open($poll);
        } catch (Throwable $throwable) {
            try {
                $this->polls->delete($poll->id, $reference);
            } catch (NotFound) {
                // Deleted already.
            }

            throw $throwable;
        }
    }

    /**
     * @return list<Candidacy>
     */
    private function standing(Election $election): array
    {
        return array_values(array_filter($this->desk->repository->candidacies($election->id()), static fn (Candidacy $candidacy): bool => $candidacy->isStanding()));
    }

    /**
     * The candidates as the options of a poll, in an order drawn by lot.
     *
     * @param list<Candidacy> $standing
     *
     * @return list<PollOption>
     */
    private function options(array $standing): array
    {
        return array_map(static fn (Candidacy $candidacy): PollOption => PollOption::of($candidacy->id(), $candidacy->name()), $this->randomizer->shuffleArray($standing));
    }
}
