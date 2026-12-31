<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\ReservationBundle\Domain\Model\BookableResource;

/**
 * What the bundle knows of a resource: the person it is, the calendars of holidays it follows, and the holidays it
 * works on. A resource without a profile is nobody's and follows no calendar.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_availability_resource')]
#[ORM\Index(name: 'phil_availability_resource_person', columns: ['person'])]
final class ResourceProfile
{
    public const int PERSON_LENGTH = 255;

    /** The most holidays worked. */
    public const int MAX_WORKED = 200;

    #[ORM\Column(name: 'person', length: self::PERSON_LENGTH, nullable: true)]
    private ?string $person = null;

    /** @var list<string> */
    #[ORM\Column(name: 'calendars', type: 'json')]
    private array $calendars = [];

    /** @var list<string> */
    #[ORM\Column(name: 'worked', type: 'json')]
    private array $worked = [];

    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: BookableResource::class)]
        #[ORM\JoinColumn(name: 'resource', nullable: false, onDelete: 'CASCADE')]
        public readonly BookableResource $resource,
    ) {
    }

    public function person(): ?string
    {
        return $this->person;
    }

    /**
     * @param ?string $person the identifier of their user, or null for nobody
     *
     * @throws InvalidStoredValue when it is longer than 255 characters, or holds a space or a control character
     */
    public function linkTo(?string $person): void
    {
        if (null !== $person && ('' === $person || !mb_check_encoding($person, 'UTF-8') || mb_strlen($person) > self::PERSON_LENGTH || 1 === preg_match('/[\s\x00-\x1F\x7F]/u', $person))) {
            throw InvalidStoredValue::because(\sprintf('The identifier of a person has 1 to %d characters, without a space or a control character.', self::PERSON_LENGTH));
        }

        $this->person = $person;
    }

    /**
     * @return list<string> the identifiers of the feeds, and `HolidayCalendars::ALMANAC`
     */
    public function calendars(): array
    {
        return $this->calendars;
    }

    /**
     * @return list<string> the keys or the names of the holidays
     */
    public function worked(): array
    {
        return $this->worked;
    }

    /**
     * @param list<string> $calendars
     * @param list<string> $worked    a name holds from one year to the next, even when a feed gives a new key each year
     *
     * @throws InvalidStoredValue when there are too many holidays
     */
    public function follow(array $calendars, array $worked = []): void
    {
        if (\count($worked) > self::MAX_WORKED) {
            throw InvalidStoredValue::because(\sprintf('A resource works on at most %d holidays by name.', self::MAX_WORKED));
        }

        $this->calendars = array_values(array_unique($calendars));
        $this->worked = array_values(array_unique($worked));
    }
}
