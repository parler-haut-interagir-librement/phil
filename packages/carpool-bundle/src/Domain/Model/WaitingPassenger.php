<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Text;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;

/**
 * A member without a ride, who chose to be on the list the team of the event reads. They leave it when they want, and
 * are taken off it as soon as a driver accepts them in that direction.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_carpool_waiting_once', columns: ['event_id', 'direction', 'member_key'])]
#[ORM\Index(name: 'phil_carpool_waiting_member', columns: ['member_key'])]
final class WaitingPassenger
{
    public const string TABLE = 'phil_carpool_waiting';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'event_id', length: 64)]
    public readonly string $event;

    #[ORM\Column(name: 'member', length: Text::MAX_MEMBER)]
    public readonly string $member;

    #[ORM\Column(name: 'member_key', length: 64, options: ['fixed' => true])]
    private string $memberKey;

    #[ORM\Embedded(class: Area::class, columnPrefix: 'area_')]
    private Area $area;

    #[ORM\Column(name: 'seats', type: 'smallint')]
    private int $seats;

    #[ORM\Column(name: 'since', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $since;

    /**
     * @throws InputRefused
     */
    public function __construct(string $id, string $event, #[ORM\Column(name: 'direction', length: 16, enumType: Direction::class)]
        public readonly Direction $direction, string $member, Area $area, int $seats, DateTimeImmutable $now)
    {
        $this->id = Text::uuid($id);
        $this->event = Text::identifier($event);
        $this->member = Text::member($member);
        $this->memberKey = Text::memberKey($member);
        $this->since = Text::utc($now);
        $this->change($area, $seats);
    }

    /**
     * @throws InputRefused
     */
    public function change(Area $area, int $seats): void
    {
        if ($seats < 1 || $seats > RideOffer::MAX_SEATS) {
            throw InputRefused::because(Refusal::Seats, ['%max%' => RideOffer::MAX_SEATS]);
        }

        $this->area = $area;
        $this->seats = $seats;
    }

    public function area(): Area
    {
        return $this->area;
    }

    public function seats(): int
    {
        return $this->seats;
    }

    public function since(): DateTimeImmutable
    {
        return $this->since;
    }
}
