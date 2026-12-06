<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application;

use DateTimeImmutable;
use Phil\IdeasBundle\Application\Contract\ConsultationPollsInterface;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Event\ConsultationClosed;
use Phil\IdeasBundle\Domain\Event\ConsultationOpened;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\ConsultationNotFound;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Consultations: a choice among 2 to 20 considered ideas of a board, put to a poll. A moderator opens and closes them;
 * those with a closing instant are closed by closeDue() once it has come. The result is kept once, by a conditional
 * write the store lets through once: of two closings at once, one keeps the result and dispatches ConsultationClosed,
 * the other reads it. While a consultation is open, its ideas are neither merged nor deleted. The service holds no
 * state between calls.
 */
final readonly class Consultations
{
    /** The most consultations closeDue() closes in one call. */
    public const int MAX_BATCH = 100;

    public function __construct(
        private IdeaBox $box,
        private ConsultationPollsInterface $polls,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Opens a consultation among ideas of a board. A moderator.
     *
     * @param list<string> $ideaIds 2 to 20 ideas of the board, still considered
     *
     * @throws ActionNotAllowed when the member does not moderate, or an idea is merged, of another board or no longer considered
     */
    public function open(string $member, string $board, string $question, array $ideaIds, ConsultationBallot $ballot = ConsultationBallot::Single, ?DateTimeImmutable $closesAt = null): Consultation
    {
        $member = Identifier::member($member);
        $board = Identifier::board($board);
        $this->box->moderator($member, $board, 'opens a consultation');
        $question = Identifier::question($question);
        $now = $this->clock->now();

        if ($closesAt instanceof DateTimeImmutable && $closesAt <= $now) {
            throw InvalidIdea::because('A consultation closes after it opens.');
        }

        $titles = [];

        foreach (Consultation::ideas($ideaIds) as $ideaId) {
            $idea = $this->box->liveIdea($ideaId);

            if ($idea->board() !== $board) {
                throw ActionNotAllowed::because('A consultation offers ideas of its own board.');
            }

            if (!$idea->status()->isConsidered()) {
                throw ActionNotAllowed::because(\sprintf('A %s idea is not offered to a consultation.', $idea->status()->value));
            }

            $titles[$idea->id()] = $idea->title();
        }

        $id = new Ulid()->toBase32();
        $pollId = $this->polls->open($id, $member, $question, $titles, $ballot, $closesAt);
        $consultation = new Consultation($id, $board, $pollId, $question, array_keys($titles), $ballot, $member, $now, $closesAt);
        $this->box->repository->saveConsultation($consultation);
        $this->events?->dispatch(new ConsultationOpened($id, $board));

        return $consultation;
    }

    /**
     * Closes the consultation and returns it with its result; a consultation already closed is returned as it is. A
     * moderator.
     *
     * @throws ConsultationNotFound
     * @throws ActionNotAllowed     when the member does not moderate the board
     */
    public function close(string $member, string $consultationId): Consultation
    {
        $member = Identifier::member($member);
        $consultation = $this->get($consultationId);
        $this->box->moderator($member, $consultation->board(), 'closes a consultation');

        if ($consultation->isOpen()) {
            $this->keep($consultation, $member);
        }

        return $this->get($consultation->id());
    }

    /**
     * Closes the consultations whose closing instant has come, the earliest first, and returns how many this call
     * closed.
     */
    public function closeDue(int $limit = self::MAX_BATCH): int
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw InvalidIdea::because(\sprintf('A batch closes 1 to %d consultations.', self::MAX_BATCH));
        }

        $closed = 0;

        foreach ($this->box->repository->dueConsultations($this->clock->now(), $limit) as $consultation) {
            if ($this->keep($consultation, null)) {
                ++$closed;
            }
        }

        return $closed;
    }

    /**
     * @throws ConsultationNotFound
     */
    public function get(string $consultationId): Consultation
    {
        return $this->box->repository->findConsultation(Identifier::id($consultationId, 'consultation')) ?? throw ConsultationNotFound::of($consultationId);
    }

    /**
     * The open consultation of the board that offers the idea, null when none does.
     */
    public function of(string $ideaId): ?Consultation
    {
        return $this->box->consultationOf($this->box->idea($ideaId));
    }

    /**
     * Closes the poll of an open consultation and keeps its result, and tells whether this call kept it.
     */
    private function keep(Consultation $consultation, ?string $member): bool
    {
        $result = $this->polls->close($consultation->pollId(), $consultation->openedBy());

        if (!$this->box->repository->closeConsultation($consultation->id(), $result, $member, $this->clock->now())) {
            return false;
        }

        $this->events?->dispatch(new ConsultationClosed($consultation->id(), $consultation->board()));

        return true;
    }
}
