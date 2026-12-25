<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Model;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Text;

/**
 * An event people share rides to, under the identifier the application gives it: its name, where it is, its time zone
 * and its span.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_carpool_event_end', columns: ['ends_at'])]
final class CarpoolEvent
{
    public const string TABLE = 'phil_carpool_event';

    /** The longest span of an event, in days. */
    public const int MAX_DAYS = 366;

    /** How many days before the event, and after it, a ride may leave. */
    public const int MARGIN_DAYS = 7;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 64)]
    public readonly string $id;

    #[ORM\Column(name: 'name', length: 200)]
    private string $name;

    #[ORM\Column(name: 'place', length: 200)]
    private string $place;

    #[ORM\Column(name: 'timezone', length: 64)]
    private string $timezone;

    #[ORM\Column(name: 'starts_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $startsAt;

    #[ORM\Column(name: 'ends_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $endsAt;

    /**
     * @throws InputRefused
     */
    public function __construct(string $id, string $name, string $place, string $timezone, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt)
    {
        $this->id = Text::identifier($id);
        $this->revise($name, $place, $timezone, $startsAt, $endsAt);
    }

    /**
     * @throws InputRefused when the event does not end after it starts, or is longer than 366 days
     */
    public function revise(string $name, string $place, string $timezone, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt): void
    {
        $length = $endsAt->getTimestamp() - $startsAt->getTimestamp();

        if ($length <= 0 || $length > self::MAX_DAYS * 86400) {
            throw InputRefused::because(Refusal::Period);
        }

        $checkedName = Text::line($name, 200);
        $checkedPlace = Text::line($place, 200);
        $this->timezone = Text::timezone($timezone)->getName();
        $this->name = $checkedName;
        $this->place = $checkedPlace;
        $this->startsAt = Text::utc($startsAt);
        $this->endsAt = Text::utc($endsAt);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function place(): string
    {
        return $this->place;
    }

    public function timezone(): DateTimeZone
    {
        return Text::timezone($this->timezone);
    }

    public function startsAt(): DateTimeImmutable
    {
        return $this->startsAt->setTimezone($this->timezone());
    }

    public function endsAt(): DateTimeImmutable
    {
        return $this->endsAt->setTimezone($this->timezone());
    }

    /**
     * When the rides of a direction may leave, first and last moment included: to the event, from a week before it until
     * it ends; from the event, from its start until a week after it.
     *
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    public function departures(Direction $direction): array
    {
        $margin = new DateInterval('P'.self::MARGIN_DAYS.'D');

        return match ($direction) {
            Direction::ToEvent => [$this->startsAt()->sub($margin), $this->endsAt()],
            Direction::FromEvent => [$this->startsAt(), $this->endsAt()->add($margin)],
        };
    }
}
