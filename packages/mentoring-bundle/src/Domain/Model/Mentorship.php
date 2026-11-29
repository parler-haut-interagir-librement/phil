<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Status\MentorshipStatus;
use Symfony\Component\Uid\Uuid;

/**
 * A mentor and a mentee in a program. Proposed — by either of them or by the application —, it starts only once both
 * accept; either may decline it while it is proposed. Its agreement says what they work toward: goals, each reached at
 * a moment kept in UTC, how often they meet and when it ends. It closes completed, with its review left to the application, or
 * withdrawn by either of them.
 *
 * @phpstan-type Goal array{title: string, reached_at: string|null}
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_mentoring_mentorship_mentor', columns: ['program', 'mentor', 'status'])]
#[ORM\Index(name: 'phil_mentoring_mentorship_mentee', columns: ['program', 'mentee', 'status'])]
final class Mentorship
{
    public const string TABLE = 'phil_mentoring_mentorship';

    /** The most goals an agreement holds. */
    public const int MAX_GOALS = 10;

    /** The longest goal, in characters. */
    public const int GOAL_LENGTH = 200;

    /** The longest time between two meetings an agreement sets, in days. */
    public const int MAX_FREQUENCY = 365;

    #[ORM\Column(name: 'mentor_accepted')]
    private bool $mentorAccepted = false;

    #[ORM\Column(name: 'mentee_accepted')]
    private bool $menteeAccepted = false;

    /** @var list<Goal> */
    #[ORM\Column(name: 'goals', type: 'json')]
    private array $goals = [];

    #[ORM\Column(name: 'frequency_days', nullable: true)]
    private ?int $frequencyDays = null;

    #[ORM\Column(name: 'ends_on', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $endsOn = null;

    #[ORM\Column(name: 'started_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $startedAt = null;

    #[ORM\Column(name: 'ended_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $endedAt = null;

    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\ManyToOne(targetEntity: Program::class)]
        #[ORM\JoinColumn(name: 'program', nullable: false, onDelete: 'CASCADE')]
        private Program $program,
        #[ORM\Column(name: 'mentor', length: Participant::LENGTH)]
        private string $mentor,
        #[ORM\Column(name: 'mentee', length: Participant::LENGTH)]
        private string $mentee,
        #[ORM\Column(name: 'status', length: 16, enumType: MentorshipStatus::class)]
        private MentorshipStatus $status,
        #[ORM\Column(name: 'proposed_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $proposedAt,
    ) {
    }

    /**
     * @throws InvalidMentoring when a participant is not an identifier, or both are the same person
     */
    public static function propose(Program $program, string $mentor, string $mentee, DateTimeImmutable $now): self
    {
        if (Participant::checked($mentor) === Participant::checked($mentee)) {
            throw InvalidMentoring::because('A person does not mentor themselves.');
        }

        return new self(Uuid::v7()->toRfc4122(), $program, $mentor, $mentee, MentorshipStatus::Proposed, $now);
    }

    public function program(): Program
    {
        return $this->program;
    }

    public function mentor(): string
    {
        return $this->mentor;
    }

    public function mentee(): string
    {
        return $this->mentee;
    }

    public function status(): MentorshipStatus
    {
        return $this->status;
    }

    /**
     * Whether the participant is the mentor or the mentee.
     */
    public function involves(string $participant): bool
    {
        return $participant === $this->mentor || $participant === $this->mentee;
    }

    /**
     * Whether the participant accepted it already.
     */
    public function acceptedBy(string $participant): bool
    {
        return ($participant === $this->mentor && $this->mentorAccepted) || ($participant === $this->mentee && $this->menteeAccepted);
    }

    /**
     * @return list<Goal> in the order the agreement gives them
     */
    public function goals(): array
    {
        return $this->goals;
    }

    public function frequencyDays(): ?int
    {
        return $this->frequencyDays;
    }

    public function endsOn(): ?DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function proposedAt(): DateTimeImmutable
    {
        return $this->proposedAt;
    }

    public function startedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function endedAt(): ?DateTimeImmutable
    {
        return $this->endedAt;
    }

    /**
     * Records the participant's acceptance; the mentorship starts with the second one.
     *
     * @return bool whether this acceptance started it
     *
     * @throws InvalidMentoring when it is not proposed, or the participant is neither of its people
     */
    public function accept(string $participant, DateTimeImmutable $now): bool
    {
        $this->expect(MentorshipStatus::Proposed, 'Only a proposed mentorship is accepted.');

        if ($participant === $this->mentor) {
            $this->mentorAccepted = true;
        } elseif ($participant === $this->mentee) {
            $this->menteeAccepted = true;
        } else {
            throw InvalidMentoring::because('Only the mentor or the mentee accepts a mentorship.');
        }

        if (!$this->mentorAccepted || !$this->menteeAccepted) {
            return false;
        }

        $this->status = MentorshipStatus::Active;
        $this->startedAt = $now;

        return true;
    }

    /**
     * @throws InvalidMentoring when it is not proposed
     */
    public function decline(DateTimeImmutable $now): void
    {
        $this->expect(MentorshipStatus::Proposed, 'Only a proposed mentorship is declined.');
        $this->close(MentorshipStatus::Declined, $now);
    }

    /**
     * Sets the agreement. A goal kept under the same title keeps the moment it was reached.
     *
     * @param list<string> $goals the goals, in order
     *
     * @throws InvalidMentoring when it is closed, or a value out of bounds
     */
    public function agree(array $goals, ?int $frequencyDays, ?DateTimeImmutable $endsOn, DateTimeImmutable $now): void
    {
        if (!$this->status->isLive()) {
            throw InvalidMentoring::because('A closed mentorship keeps its agreement.');
        }

        if (\count($goals) > self::MAX_GOALS) {
            throw InvalidMentoring::because(\sprintf('An agreement holds at most %d goals.', self::MAX_GOALS));
        }

        if (null !== $frequencyDays && ($frequencyDays < 1 || $frequencyDays > self::MAX_FREQUENCY)) {
            throw InvalidMentoring::because(\sprintf('The people of a mentorship meet every 1 to %d days.', self::MAX_FREQUENCY));
        }

        if ($endsOn instanceof DateTimeImmutable && $endsOn <= $now) {
            throw InvalidMentoring::because('An agreement ends in the future.');
        }

        $reached = array_column($this->goals, 'reached_at', 'title');
        $agreed = [];

        foreach ($goals as $goal) {
            $title = trim($goal);

            if ('' === $title || mb_strlen($title) > self::GOAL_LENGTH) {
                throw InvalidMentoring::because(\sprintf('A goal has 1 to %d characters.', self::GOAL_LENGTH));
            }

            $agreed[] = ['title' => $title, 'reached_at' => $reached[$title] ?? null];
        }

        $this->goals = $agreed;
        $this->frequencyDays = $frequencyDays;
        $this->endsOn = $endsOn;
    }

    /**
     * Marks a goal of the agreement reached.
     *
     * @param int $goal the goal's position in the agreement, from 0
     *
     * @return bool whether it was not reached yet
     *
     * @throws InvalidMentoring when it is not active, or the agreement holds no such goal
     */
    public function reach(int $goal, DateTimeImmutable $now): bool
    {
        $this->expect(MentorshipStatus::Active, 'Only an active mentorship reaches its goals.');

        if (!isset($this->goals[$goal])) {
            throw InvalidMentoring::because('The agreement holds no such goal.');
        }

        if (null !== $this->goals[$goal]['reached_at']) {
            return false;
        }

        $goals = $this->goals;
        $goals[$goal] = ['title' => $goals[$goal]['title'], 'reached_at' => $now->setTimezone(new DateTimeZone('UTC'))->format(\DATE_ATOM)];
        $this->goals = $goals;

        return true;
    }

    /**
     * @throws InvalidMentoring when it is not active
     */
    public function complete(DateTimeImmutable $now): void
    {
        $this->expect(MentorshipStatus::Active, 'Only an active mentorship is completed.');
        $this->close(MentorshipStatus::Completed, $now);
    }

    /**
     * Ends it early: a proposal taken back, or an active mentorship stopped.
     *
     * @throws InvalidMentoring when it is closed already
     */
    public function withdraw(DateTimeImmutable $now): void
    {
        if (!$this->status->isLive()) {
            throw InvalidMentoring::because('A closed mentorship is not withdrawn.');
        }

        $this->close(MentorshipStatus::Withdrawn, $now);
    }

    private function expect(MentorshipStatus $status, string $reason): void
    {
        if ($status !== $this->status) {
            throw InvalidMentoring::because($reason);
        }
    }

    private function close(MentorshipStatus $status, DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->endedAt = $now;
    }
}
