<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Text;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * A ride a member offers, to the event or from it. `other` is the ride of the same driver the other way, when both were
 * offered together.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_carpool_ride_event', columns: ['event_id', 'direction', 'departs_at'])]
#[ORM\Index(name: 'phil_carpool_ride_driver', columns: ['driver_key'])]
final class Ride
{
    public const string TABLE = 'phil_carpool_ride';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'event_id', length: 64)]
    public readonly string $event;

    #[ORM\Column(name: 'driver', length: Text::MAX_MEMBER)]
    public readonly string $driver;

    #[ORM\Column(name: 'driver_key', length: 64, options: ['fixed' => true])]
    private string $driverKey;

    #[ORM\Column(name: 'other_id', length: 36, nullable: true, options: ['fixed' => true])]
    private ?string $other = null;

    #[ORM\Column(name: 'departs_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $departsAt;

    #[ORM\Embedded(class: Area::class, columnPrefix: 'area_')]
    private Area $area;

    #[ORM\Column(name: 'meeting_point', type: 'text')]
    private string $meetingPoint;

    #[ORM\Column(name: 'seats', type: 'smallint')]
    private int $seats;

    #[ORM\Column(name: 'kilometers', type: 'integer')]
    private int $kilometers;

    #[ORM\Column(name: 'contribution', type: 'integer')]
    private int $contribution;

    #[ORM\Column(name: 'currency', length: 3, options: ['fixed' => true])]
    private string $currency;

    /** @var list<string> */
    #[ORM\Column(name: 'features', type: 'json')]
    private array $features;

    #[ORM\Column(name: 'offered_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $offeredAt;

    /**
     * @throws InputRefused
     */
    public function __construct(string $id, string $event, #[ORM\Column(name: 'direction', length: 16, enumType: Direction::class)]
        public readonly Direction $direction, string $driver, RideOffer $offer, DateTimeImmutable $now)
    {
        $this->id = Text::uuid($id);
        $this->event = Text::identifier($event);
        $this->driver = Text::member($driver);
        $this->driverKey = Text::memberKey($driver);
        $this->offeredAt = Text::utc($now);
        $this->write($offer);
    }

    /**
     * Changes the ride. Once seats are taken, there are no fewer than those, and none costs more than what the
     * passengers agreed to.
     *
     * @param int $taken the seats accepted
     *
     * @throws InputRefused
     */
    public function change(RideOffer $offer, int $taken): void
    {
        if ($offer->seats < $taken) {
            throw InputRefused::because(Refusal::SeatsTaken, ['%taken%' => $taken]);
        }

        if ($taken > 0 && (!$offer->contribution->currency->equals($this->contribution()->currency) || $offer->contribution->isGreaterThan($this->contribution()))) {
            throw InputRefused::because(Refusal::ContributionRaised);
        }

        $this->write($offer);
    }

    public function pairWith(self $other): void
    {
        $this->other = $other->id;
        $other->other = $this->id;
    }

    /**
     * Forgets the ride the other way, cancelled.
     */
    public function unpair(): void
    {
        $this->other = null;
    }

    public function isDrivenBy(string $member): bool
    {
        return $this->driver === $member;
    }

    public function hasLeftAt(DateTimeImmutable $now): bool
    {
        return $this->departsAt <= $now;
    }

    public function other(): ?string
    {
        return $this->other;
    }

    public function departsAt(DateTimeZone $timezone): DateTimeImmutable
    {
        return $this->departsAt->setTimezone($timezone);
    }

    public function area(): Area
    {
        return $this->area;
    }

    /**
     * Where exactly to meet: for the driver and the passengers accepted only.
     */
    public function meetingPoint(): string
    {
        return $this->meetingPoint;
    }

    public function seats(): int
    {
        return $this->seats;
    }

    public function kilometers(): int
    {
        return $this->kilometers;
    }

    /**
     * What each seat is asked for.
     */
    public function contribution(): Money
    {
        return Money::of($this->contribution, Currency::of($this->currency));
    }

    /**
     * @return list<RideFeature>
     */
    public function features(): array
    {
        return array_values(array_filter(array_map(RideFeature::tryFrom(...), $this->features)));
    }

    public function offeredAt(): DateTimeImmutable
    {
        return $this->offeredAt;
    }

    private function write(RideOffer $offer): void
    {
        $this->departsAt = Text::utc($offer->departsAt);
        // Two rides offered together share the area given: each keeps its own.
        $this->area = clone $offer->area;
        $this->meetingPoint = $offer->meetingPoint;
        $this->seats = $offer->seats;
        $this->kilometers = $offer->kilometers;
        $this->contribution = $offer->contribution->minorUnits;
        $this->currency = $offer->contribution->currency->code;
        $this->features = array_map(static fn (RideFeature $feature): string => $feature->value, $offer->features);
    }
}
