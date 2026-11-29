<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Symfony\Component\Uid\Uuid;

/**
 * A meeting the people of an active mentorship held, from its start to its end. The follow-up counts the time to the
 * next meeting from the end of the last one. Booking the meeting beforehand is the application's part.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_mentoring_meeting_mentorship', columns: ['mentorship', 'ends_at'])]
final class Meeting
{
    public const string TABLE = 'phil_mentoring_meeting';

    /** The longest meeting, in hours. */
    public const int MAX_HOURS = 24;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\ManyToOne(targetEntity: Mentorship::class)]
        #[ORM\JoinColumn(name: 'mentorship', nullable: false, onDelete: 'CASCADE')]
        private Mentorship $mentorship,
        #[ORM\Column(name: 'starts_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $startsAt,
        #[ORM\Column(name: 'ends_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $endsAt,
    ) {
    }

    /**
     * @throws InvalidMentoring when the end does not come after the start, the meeting lasts more than a day, or it
     *                          ends after now
     */
    public static function held(Mentorship $mentorship, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, DateTimeImmutable $now): self
    {
        if ($endsAt <= $startsAt) {
            throw InvalidMentoring::because('A meeting ends after it starts.');
        }

        if ($endsAt->getTimestamp() - $startsAt->getTimestamp() > self::MAX_HOURS * 3_600) {
            throw InvalidMentoring::because(\sprintf('A meeting lasts at most %d hours.', self::MAX_HOURS));
        }

        if ($endsAt > $now) {
            throw InvalidMentoring::because('A meeting is recorded once it is over.');
        }

        return new self(Uuid::v7()->toRfc4122(), $mentorship, $startsAt, $endsAt);
    }

    public function mentorship(): Mentorship
    {
        return $this->mentorship;
    }

    public function startsAt(): DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function endsAt(): DateTimeImmutable
    {
        return $this->endsAt;
    }
}
