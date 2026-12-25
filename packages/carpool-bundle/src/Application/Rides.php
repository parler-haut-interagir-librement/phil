<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application;

use Closure;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Event\RideCancelled;
use Phil\CarpoolBundle\Domain\Event\RideChanged;
use Phil\CarpoolBundle\Domain\Event\RideOffered;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The rides the drivers offer, change and cancel. A driver reaches their own rides only; whether they take part in the
 * event is for the caller to check.
 */
final readonly class Rides
{
    /** The most rides of an event, both directions together. */
    public const int MAX_PER_EVENT = 1000;

    /** The most rides a driver offers at an event. */
    public const int MAX_PER_DRIVER = 10;

    /**
     * @param int $maxSeats the most seats a car has for passengers
     */
    public function __construct(
        private CarpoolRepository $repository,
        private CostSharing $costs,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
        public int $maxSeats = 7,
    ) {
    }

    /**
     * @throws NotFound     when there is no such event
     * @throws InputRefused
     */
    public function offer(string $event, string $driver, Direction $direction, RideOffer $offer): Ride
    {
        return $this->add($event, $driver, [[$direction, $offer]])[0];
    }

    /**
     * Offers the ride to the event and the one back, which point to each other.
     *
     * @return array{Ride, Ride} the ride to the event, then the one back
     *
     * @throws NotFound     when there is no such event
     * @throws InputRefused
     */
    public function offerBothWays(string $event, string $driver, RideOffer $there, RideOffer $back): array
    {
        if ($back->departsAt <= $there->departsAt) {
            throw InputRefused::because(Refusal::ReturnBeforeOutbound);
        }

        $rides = $this->add($event, $driver, [[Direction::ToEvent, $there], [Direction::FromEvent, $back]]);

        return [$rides[0], $rides[1]];
    }

    /**
     * @throws NotFound     when the driver has no such ride
     * @throws InputRefused when it left, has fewer seats than those taken, or costs its passengers more
     */
    public function change(string $ride, string $driver, RideOffer $offer): Ride
    {
        [$changed, $passengers] = $this->own($ride, $driver, function (CarpoolEvent $event, Ride $ride) use ($offer): array {
            $accepted = array_values(array_filter($this->repository->requestsFor([$ride->id])[$ride->id] ?? [], static fn (SeatRequest $request): bool => $request->is(RequestStatus::Accepted)));

            if ($ride->hasLeftAt($this->clock->now())) {
                throw InputRefused::because(Refusal::Departed);
            }

            $this->check($event, $ride->direction, $offer);
            $ride->change($offer, array_sum(array_map(static fn (SeatRequest $request): int => $request->seats(), $accepted)));

            return [$ride, array_map(static fn (SeatRequest $request): string => $request->passenger, $accepted)];
        });
        $this->dispatcher?->dispatch(new RideChanged($changed->event, $changed->id, $passengers));

        return $changed;
    }

    /**
     * Cancels a ride: it is deleted with its requests. The ride the other way, when there is one, stays.
     *
     * @throws NotFound when the driver has no such ride
     */
    public function cancel(string $ride, string $driver): void
    {
        $cancelled = $this->own($ride, $driver, $this->delete(...));
        $this->dispatcher?->dispatch($cancelled);
    }

    /**
     * Cancels a ride for its driver: for the team of the event, never offered to a member.
     *
     * @throws NotFound when the event has no such ride
     */
    public function removeFrom(string $event, string $ride): void
    {
        $cancelled = $this->repository->lock($event, function (CarpoolEvent $locked) use ($ride): RideCancelled {
            $found = $this->repository->ride($ride);

            return $found instanceof Ride && $found->event === $locked->id ? $this->delete($locked, $found) : throw NotFound::of('ride');
        });
        $this->dispatcher?->dispatch($cancelled);
    }

    /**
     * @param non-empty-list<array{Direction, RideOffer}> $offers
     *
     * @return non-empty-list<Ride>
     *
     * @throws NotFound
     * @throws InputRefused
     */
    private function add(string $event, string $driver, array $offers): array
    {
        $rides = $this->repository->lock($event, function (CarpoolEvent $locked) use ($driver, $offers): array {
            if (\count($this->repository->ridesOf($driver, $locked->id)) + \count($offers) > self::MAX_PER_DRIVER) {
                throw InputRefused::because(Refusal::TooManyRides, ['%max%' => self::MAX_PER_DRIVER]);
            }

            if ($this->repository->countRides($locked->id) + \count($offers) > self::MAX_PER_EVENT) {
                throw InputRefused::because(Refusal::EventFull);
            }

            $rides = [];

            foreach ($offers as [$direction, $offer]) {
                $this->check($locked, $direction, $offer);
                $rides[] = new Ride(Uuid::v7()->toRfc4122(), $locked->id, $direction, $driver, $offer, $this->clock->now());
            }

            if (isset($rides[1])) {
                $rides[0]->pairWith($rides[1]);
            }

            foreach ($rides as $ride) {
                $this->repository->add($ride);
            }

            return $rides;
        });

        foreach ($rides as $ride) {
            $this->dispatcher?->dispatch(new RideOffered($ride->event, $ride->id));
        }

        return $rides;
    }

    /**
     * @throws InputRefused
     */
    private function check(CarpoolEvent $event, Direction $direction, RideOffer $offer): void
    {
        [$from, $until] = $event->departures($direction);

        if ($offer->departsAt <= $this->clock->now() || $offer->departsAt < $from || $offer->departsAt > $until) {
            throw InputRefused::because(Refusal::Departure);
        }

        if ($offer->seats > $this->maxSeats) {
            throw InputRefused::because(Refusal::Seats, ['%max%' => $this->maxSeats]);
        }

        $this->costs->check($offer);
    }

    private function delete(CarpoolEvent $event, Ride $ride): RideCancelled
    {
        $requests = $this->repository->requestsFor([$ride->id])[$ride->id] ?? [];
        $other = null === $ride->other() ? null : $this->repository->ride($ride->other());
        $told = array_filter($requests, static fn (SeatRequest $request): bool => !$request->is(RequestStatus::Declined));

        foreach ($requests as $request) {
            $this->repository->remove($request);
        }

        $other?->unpair();
        $this->repository->remove($ride);

        return new RideCancelled($event->id, $ride->id, $ride->driver, array_values(array_map(static fn (SeatRequest $request): string => $request->passenger, $told)));
    }

    /**
     * @template T
     *
     * @param Closure(CarpoolEvent, Ride): T $work
     *
     * @return T
     *
     * @throws NotFound
     */
    private function own(string $ride, string $driver, Closure $work): mixed
    {
        $event = $this->repository->ride($ride)->event ?? throw NotFound::of('ride');

        return $this->repository->lock($event, function (CarpoolEvent $locked) use ($ride, $driver, $work): mixed {
            $found = $this->repository->ride($ride);

            return $found instanceof Ride && $found->isDrivenBy($driver) ? $work($locked, $found) : throw NotFound::of('ride');
        });
    }
}
