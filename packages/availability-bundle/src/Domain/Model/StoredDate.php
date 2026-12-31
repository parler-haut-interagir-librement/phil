<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\Availability\CalendarDays;
use Phil\Availability\DateException;
use Phil\Availability\Exception\AvailabilityException;
use Phil\AvailabilityBundle\Domain\ValueObject\StoredDateId;
use Phil\ReservationBundle\Domain\Model\BookableResource;

/**
 * The hours of a resource on one day, in place of those of its week, or none when it is closed.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_availability_date')]
#[ORM\UniqueConstraint(name: 'phil_availability_date_day', columns: ['resource', 'day'])]
final class StoredDate
{
    /**
     * @param list<array{int, int}> $hours
     */
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id')]
        private StoredDateId $id,
        #[ORM\ManyToOne(targetEntity: BookableResource::class)]
        #[ORM\JoinColumn(name: 'resource', nullable: false, onDelete: 'CASCADE')]
        private BookableResource $resource,
        #[ORM\Column(name: 'day', type: 'date_immutable')]
        private DateTimeImmutable $day,
        #[ORM\Column(name: 'hours', type: 'json')]
        private array $hours,
    ) {
    }

    /**
     * @param list<array{int, int}> $hours the ranges, in minutes of the day, up to 2880; none when closed
     *
     * @throws AvailabilityException when the day or a range is not one
     */
    public static function of(BookableResource $resource, string $day, array $hours): self
    {
        $exception = new DateException($day, $hours);

        return new self(StoredDateId::generate(), $resource, CalendarDays::midnight($day, new DateTimeZone('UTC')), $exception->hours);
    }

    /**
     * @param list<array{int, int}> $hours
     *
     * @throws AvailabilityException when a range is not one
     */
    public function change(array $hours): void
    {
        $this->hours = new DateException($this->day(), $hours)->hours;
    }

    public function id(): StoredDateId
    {
        return $this->id;
    }

    public function resource(): BookableResource
    {
        return $this->resource;
    }

    /**
     * As `Y-m-d`.
     */
    public function day(): string
    {
        return $this->day->format('Y-m-d');
    }

    public function toException(): DateException
    {
        return new DateException($this->day(), $this->hours);
    }
}
