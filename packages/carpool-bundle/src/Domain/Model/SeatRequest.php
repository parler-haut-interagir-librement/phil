<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Text;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;

/**
 * The seats a member asks for in a ride, one request per member and ride.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_carpool_request_once', columns: ['ride_id', 'passenger_key'])]
#[ORM\Index(name: 'phil_carpool_request_event', columns: ['event_id', 'passenger_key'])]
#[ORM\Index(name: 'phil_carpool_request_passenger', columns: ['passenger_key'])]
final class SeatRequest
{
    public const string TABLE = 'phil_carpool_request';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'event_id', length: 64)]
    public readonly string $event;

    #[ORM\Column(name: 'ride_id', length: 36, options: ['fixed' => true])]
    public readonly string $ride;

    #[ORM\Column(name: 'passenger', length: Text::MAX_MEMBER)]
    public readonly string $passenger;

    #[ORM\Column(name: 'passenger_key', length: 64, options: ['fixed' => true])]
    private string $passengerKey;

    #[ORM\Column(name: 'seats', type: 'smallint')]
    private int $seats;

    #[ORM\Column(name: 'status', length: 16, enumType: RequestStatus::class)]
    private RequestStatus $status;

    #[ORM\Column(name: 'asked_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $askedAt;

    /**
     * @param bool $proposed whether the team of the event offers the place, to be confirmed by the passenger
     *
     * @throws InputRefused
     */
    public function __construct(string $id, Ride $ride, string $passenger, int $seats, DateTimeImmutable $now, bool $proposed = false)
    {
        $this->id = Text::uuid($id);
        $this->event = $ride->event;
        $this->ride = $ride->id;
        $this->passenger = Text::member($passenger);
        $this->passengerKey = Text::memberKey($passenger);
        $this->seats = $this->seatsAsked($seats);
        $this->status = $proposed ? RequestStatus::Proposed : RequestStatus::Pending;
        $this->askedAt = Text::utc($now);
    }

    /**
     * The passenger takes up the proposal of the team: the driver has it to answer.
     *
     * @throws InputRefused
     */
    public function confirm(int $seats, DateTimeImmutable $now): void
    {
        $this->expect(Refusal::NotPending, RequestStatus::Proposed);
        $this->seats = $this->seatsAsked($seats);
        $this->status = RequestStatus::Pending;
        $this->askedAt = Text::utc($now);
    }

    /**
     * @throws InputRefused
     */
    public function accept(): void
    {
        $this->expect(Refusal::NotPending, RequestStatus::Pending);
        $this->status = RequestStatus::Accepted;
    }

    /**
     * The driver says no, or takes back the seats they gave.
     *
     * @throws InputRefused
     */
    public function decline(): void
    {
        $this->expect(Refusal::NotPending, RequestStatus::Pending, RequestStatus::Accepted);
        $this->status = RequestStatus::Declined;
    }

    /**
     * The driver undoes their refusal: the request waits for their answer again.
     *
     * @throws InputRefused
     */
    public function reconsider(): void
    {
        $this->expect(Refusal::NotDeclined, RequestStatus::Declined);
        $this->status = RequestStatus::Pending;
    }

    public function isAskedBy(string $member): bool
    {
        return $this->passenger === $member;
    }

    public function is(RequestStatus $status): bool
    {
        return $this->status === $status;
    }

    public function seats(): int
    {
        return $this->seats;
    }

    public function status(): RequestStatus
    {
        return $this->status;
    }

    public function askedAt(): DateTimeImmutable
    {
        return $this->askedAt;
    }

    /**
     * @throws InputRefused
     */
    private function expect(Refusal $otherwise, RequestStatus ...$statuses): void
    {
        if (!\in_array($this->status, $statuses, true)) {
            throw InputRefused::because($otherwise);
        }
    }

    /**
     * @throws InputRefused
     */
    private function seatsAsked(int $seats): int
    {
        return $seats >= 1 && $seats <= RideOffer::MAX_SEATS ? $seats : throw InputRefused::because(Refusal::Seats, ['%max%' => RideOffer::MAX_SEATS]);
    }
}
