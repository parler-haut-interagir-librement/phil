<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\Availability\Absence;
use Phil\Availability\AbsenceReason;
use Phil\Availability\Exception\InvalidAbsence;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Model\BookableResource;

/**
 * An absence kept in the database. `toAbsence()` gives that of `phil/availability`, which checks every value.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_availability_absence')]
#[ORM\Index(name: 'phil_availability_absence_period', columns: ['resource', 'starts_at', 'ends_at'])]
#[ORM\Index(name: 'phil_availability_absence_end', columns: ['ends_at'])]
final class StoredAbsence
{
    /** The longest public note, in characters: what a page of `phil/booking-bundle` shows whole. */
    public const int PUBLIC_NOTE_LENGTH = 500;

    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id')]
        private AbsenceId $id,
        #[ORM\ManyToOne(targetEntity: BookableResource::class)]
        #[ORM\JoinColumn(name: 'resource', nullable: false, onDelete: 'CASCADE')]
        private BookableResource $resource,
        #[ORM\Column(name: 'starts_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $startsAt,
        #[ORM\Column(name: 'ends_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $endsAt,
        #[ORM\Column(name: 'reason', length: 16, enumType: AbsenceReason::class)]
        private AbsenceReason $reason,
        #[ORM\Column(name: 'shows_reason')]
        private bool $showsReason,
        #[ORM\Column(name: 'public_note', length: self::PUBLIC_NOTE_LENGTH, nullable: true)]
        private ?string $publicNote,
        #[ORM\Column(name: 'private_note', length: Absence::MAX_NOTE_LENGTH, nullable: true)]
        private ?string $privateNote,
        #[ORM\ManyToOne(targetEntity: BookableResource::class)]
        #[ORM\JoinColumn(name: 'forward_to', nullable: true, onDelete: 'SET NULL')]
        private ?BookableResource $forwardTo,
    ) {
    }

    /**
     * @throws InvalidAbsence     when a note is out of bounds, or the resource is forwarded to itself
     * @throws InvalidStoredValue when the public note is longer than 500 characters
     */
    public static function of(
        AbsenceId $id,
        BookableResource $resource,
        Interval $interval,
        AbsenceReason $reason = AbsenceReason::Unspecified,
        bool $showsReason = false,
        ?string $publicNote = null,
        ?string $privateNote = null,
        ?BookableResource $forwardTo = null,
    ): self {
        $absence = new self($id, $resource, $interval->start, $interval->end, $reason, $showsReason, $publicNote, $privateNote, $forwardTo);
        $absence->check();

        return $absence;
    }

    /**
     * Takes every value of another absence but its identifier.
     */
    public function changeTo(self $other): void
    {
        $this->resource = $other->resource;
        $this->startsAt = $other->startsAt;
        $this->endsAt = $other->endsAt;
        $this->reason = $other->reason;
        $this->showsReason = $other->showsReason;
        $this->publicNote = $other->publicNote;
        $this->privateNote = $other->privateNote;
        $this->forwardTo = $other->forwardTo;
    }

    public function toAbsence(): Absence
    {
        return new Absence(
            $this->id->toString(),
            $this->resource->id,
            $this->interval(),
            $this->reason,
            $this->showsReason,
            $this->publicNote,
            $this->privateNote,
            $this->forwardTo?->id,
        );
    }

    public function id(): AbsenceId
    {
        return $this->id;
    }

    public function resource(): BookableResource
    {
        return $this->resource;
    }

    /**
     * On the clock of the resource.
     */
    public function interval(): Interval
    {
        $zone = $this->resource->timezone();

        return new Interval($this->startsAt->setTimezone($zone), $this->endsAt->setTimezone($zone));
    }

    public function reason(): AbsenceReason
    {
        return $this->reason;
    }

    public function showsReason(): bool
    {
        return $this->showsReason;
    }

    public function publicNote(): ?string
    {
        return $this->publicNote;
    }

    public function privateNote(): ?string
    {
        return $this->privateNote;
    }

    public function forwardTo(): ?BookableResource
    {
        return $this->forwardTo;
    }

    public function version(): int
    {
        return $this->version;
    }

    private function check(): void
    {
        $this->toAbsence();

        if (null !== $this->publicNote && mb_strlen($this->publicNote) > self::PUBLIC_NOTE_LENGTH) {
            throw InvalidStoredValue::because(\sprintf('A public note has at most %d characters.', self::PUBLIC_NOTE_LENGTH));
        }
    }
}
