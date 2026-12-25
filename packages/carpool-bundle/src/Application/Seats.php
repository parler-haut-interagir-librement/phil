<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application;

use Closure;
use Phil\CarpoolBundle\Application\Contract\MemberMeetings;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Event\SeatAccepted;
use Phil\CarpoolBundle\Domain\Event\SeatDeclined;
use Phil\CarpoolBundle\Domain\Event\SeatRequested;
use Phil\CarpoolBundle\Domain\Event\SeatWithdrawn;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Phil\CarpoolBundle\Domain\Text;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The seats passengers ask for and drivers give. A request reserves nothing: the seats are given when the driver
 * accepts, and a passenger has seats in one ride at most in each direction of an event.
 */
final readonly class Seats
{
    /** The most requests a passenger has without an answer at an event. */
    public const int MAX_OPEN = 10;

    public function __construct(
        private CarpoolRepository $repository,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?MemberMeetings $meetings = null,
    ) {
    }

    /**
     * Asks for seats in a ride, or takes up the proposal the team of the event made for it.
     *
     * @param bool $bothWays whether to ask for as many seats in the ride the other way: both are asked for, or none
     *
     * @return non-empty-list<SeatRequest>
     *
     * @throws NotFound     when there is no such ride for this member
     * @throws InputRefused
     */
    public function ask(string $ride, string $passenger, int $seats = 1, bool $bothWays = false): array
    {
        Text::member($passenger);
        $event = $this->repository->ride($ride)->event ?? throw NotFound::of('ride');
        [$asked, $events] = $this->repository->lock($event, function (CarpoolEvent $locked) use ($ride, $passenger, $seats, $bothWays): array {
            $first = $this->repository->ride($ride) ?? throw NotFound::of('ride');
            $rides = $bothWays ? [$first, $this->repository->ride((string) $first->other()) ?? throw NotFound::of('ride')] : [$first];
            $requests = $this->repository->requestsFor(array_map(static fn (Ride $one): string => $one->id, $rides));
            $open = array_filter($this->repository->requestsOf($passenger, $locked->id), static fn (SeatRequest $request): bool => $request->is(RequestStatus::Pending));

            if (\count($open) + \count($rides) > self::MAX_OPEN) {
                throw InputRefused::because(Refusal::TooManyRequests, ['%max%' => self::MAX_OPEN]);
            }

            foreach ($rides as $one) {
                $this->checkAsked($one, $passenger, $seats, $requests[$one->id] ?? []);
            }

            $asked = [];

            foreach ($rides as $one) {
                $asked[] = $this->put($one, $passenger, $seats, $requests[$one->id] ?? []);
            }

            return [$asked, array_map(static fn (Ride $one, SeatRequest $request): SeatRequested => new SeatRequested($one->event, $one->id, $request->id, $one->driver), $rides, $asked)];
        });

        foreach ($events as $one) {
            $this->dispatcher?->dispatch($one);
        }

        return $asked;
    }

    /**
     * Takes back a request, gives back the seats given, or turns down a proposal of the team.
     *
     * @throws NotFound when the passenger has no such request
     */
    public function withdraw(string $request, string $passenger): void
    {
        $event = $this->locked($request, function (Ride $ride, SeatRequest $found) use ($passenger): ?SeatWithdrawn {
            // A request declined stays until the purge, so that it is not made again.
            if (!$found->isAskedBy($passenger) || $found->is(RequestStatus::Declined)) {
                throw NotFound::of('request');
            }

            $this->repository->remove($found);

            // The driver never knew of a proposal.
            return $found->is(RequestStatus::Proposed) ? null : new SeatWithdrawn($ride->event, $ride->id, $found->id, $ride->driver, $found->is(RequestStatus::Accepted));
        });

        if ($event instanceof SeatWithdrawn) {
            $this->dispatcher?->dispatch($event);
        }
    }

    /**
     * Gives a passenger the seats they ask for. Their other requests in that direction are deleted, and they leave the
     * waiting list.
     *
     * @throws NotFound     when the driver has no such request to answer
     * @throws InputRefused when the ride left, has no longer enough seats, or the passenger has a place elsewhere or is kept
     *                      apart from someone in the car, which is not said
     */
    public function accept(string $request, string $driver): void
    {
        $accepted = $this->locked($request, function (Ride $ride, SeatRequest $found) use ($driver): SeatAccepted {
            $this->checkDriver($ride, $found, $driver);
            $requests = $this->repository->requestsFor([$ride->id])[$ride->id] ?? [];
            $same = $this->repository->requestsOf($found->passenger, $ride->event, $ride->direction);
            $waiting = $this->repository->waitingOf($found->passenger, $ride->event);

            if ($ride->hasLeftAt($this->clock->now())) {
                throw InputRefused::because(Refusal::Departed);
            }

            if ($found->is(RequestStatus::Pending) && $found->seats() > self::left($ride, $requests)) {
                throw InputRefused::because(Refusal::NotEnoughSeats);
            }

            // Someone accepted, or a block made, since the request was: these two never share the car.
            if ($found->is(RequestStatus::Pending) && [] !== ($this->meetings?->keptApart($found->passenger, self::aboard($ride, $requests)) ?? [])) {
                throw InputRefused::because(Refusal::AcceptanceUnavailable);
            }

            if (array_any($same, static fn (SeatRequest $one): bool => $one->id !== $found->id && $one->is(RequestStatus::Accepted))) {
                throw InputRefused::because(Refusal::AlreadyPlaced);
            }

            $found->accept();

            foreach ($same as $one) {
                if ($one->is(RequestStatus::Pending) || $one->is(RequestStatus::Proposed)) {
                    $this->repository->remove($one);
                }
            }

            foreach (array_filter($waiting, static fn (WaitingPassenger $one): bool => $one->direction === $ride->direction) as $one) {
                $this->repository->remove($one);
            }

            return new SeatAccepted($ride->event, $ride->id, $found->id, $found->passenger);
        });
        $this->dispatcher?->dispatch($accepted);
    }

    /**
     * Says no to a passenger, or takes back the seats given. The passenger does not ask for this ride again, unless the
     * driver undoes it: see `reconsider()`.
     *
     * @throws NotFound     when the driver has no such request
     * @throws InputRefused when it is declined already
     */
    public function decline(string $request, string $driver): void
    {
        $declined = $this->locked($request, function (Ride $ride, SeatRequest $found) use ($driver): SeatDeclined {
            $this->checkDriver($ride, $found, $driver);
            $wasAccepted = $found->is(RequestStatus::Accepted);
            $found->decline();

            return new SeatDeclined($ride->event, $ride->id, $found->id, $found->passenger, $wasAccepted);
        });
        $this->dispatcher?->dispatch($declined);
    }

    /**
     * Undoes a refusal: the request waits for the driver's answer again. Nobody is told, since nothing is given yet: the
     * passenger is once the driver accepts.
     *
     * @throws NotFound     when the driver has no such request
     * @throws InputRefused when it is not declined, the ride left, or the passenger has a place elsewhere since
     */
    public function reconsider(string $request, string $driver): void
    {
        $this->locked($request, function (Ride $ride, SeatRequest $found) use ($driver): void {
            $this->checkDriver($ride, $found, $driver);

            if ($ride->hasLeftAt($this->clock->now())) {
                throw InputRefused::because(Refusal::Departed);
            }

            if ($this->isPlaced($found->passenger, $ride, except: $found->id)) {
                throw InputRefused::because(Refusal::AlreadyPlaced);
            }

            $found->reconsider();
        });
    }

    /**
     * Deletes a request, whatever its status, and tells nobody: for the erasure of a member's data.
     *
     * @throws NotFound
     */
    public function forget(string $request): void
    {
        $this->locked($request, function (Ride $ride, SeatRequest $found): void {
            $this->repository->remove($found);
        });
    }

    /**
     * The seats of a ride nobody has yet.
     *
     * @param list<SeatRequest> $requests every request for the ride
     */
    public static function left(Ride $ride, array $requests): int
    {
        return $ride->seats() - array_sum(array_map(static fn (SeatRequest $request): int => $request->is(RequestStatus::Accepted) ? $request->seats() : 0, $requests));
    }

    /**
     * The people a passenger would sit with: the driver and the passengers accepted.
     *
     * @param list<SeatRequest> $requests every request for the ride
     *
     * @return non-empty-list<string>
     */
    public static function aboard(Ride $ride, array $requests): array
    {
        $passengers = array_filter($requests, static fn (SeatRequest $request): bool => $request->is(RequestStatus::Accepted));

        return [$ride->driver, ...array_map(static fn (SeatRequest $request): string => $request->passenger, $passengers)];
    }

    /**
     * @param list<SeatRequest> $requests
     *
     * @throws NotFound
     * @throws InputRefused
     */
    private function checkAsked(Ride $ride, string $passenger, int $seats, array $requests): void
    {
        if ($ride->isDrivenBy($passenger)) {
            throw InputRefused::because(Refusal::OwnRide);
        }

        // Someone kept apart learns nothing: the ride does not exist for them.
        if ([] !== ($this->meetings?->keptApart($passenger, self::aboard($ride, $requests)) ?? [])) {
            throw NotFound::of('ride');
        }

        if ($ride->hasLeftAt($this->clock->now())) {
            throw InputRefused::because(Refusal::Departed);
        }

        if (array_any($requests, static fn (SeatRequest $one): bool => $one->isAskedBy($passenger) && !$one->is(RequestStatus::Proposed))) {
            throw InputRefused::because(Refusal::AlreadyAsked);
        }

        if ($this->isPlaced($passenger, $ride)) {
            throw InputRefused::because(Refusal::AlreadyPlaced);
        }

        if ($seats > self::left($ride, $requests)) {
            throw InputRefused::because(Refusal::NotEnoughSeats);
        }
    }

    /**
     * Whether someone has a seat in the direction of a ride.
     *
     * @param string|null $except a request left out of the count
     */
    private function isPlaced(string $passenger, Ride $ride, ?string $except = null): bool
    {
        return array_any($this->repository->requestsOf($passenger, $ride->event, $ride->direction), static fn (SeatRequest $one): bool => $one->id !== $except && $one->is(RequestStatus::Accepted));
    }

    /**
     * @param list<SeatRequest> $requests
     *
     * @throws InputRefused
     */
    private function put(Ride $ride, string $passenger, int $seats, array $requests): SeatRequest
    {
        $proposed = array_find($requests, static fn (SeatRequest $one): bool => $one->isAskedBy($passenger));

        if ($proposed instanceof SeatRequest) {
            $proposed->confirm($seats, $this->clock->now());

            return $proposed;
        }

        $request = new SeatRequest(Uuid::v7()->toRfc4122(), $ride, $passenger, $seats, $this->clock->now());
        $this->repository->add($request);

        return $request;
    }

    /**
     * @throws NotFound
     */
    private function checkDriver(Ride $ride, SeatRequest $request, string $driver): void
    {
        // A proposal the passenger did not take up is not for the driver to see.
        if (!$ride->isDrivenBy($driver) || $request->is(RequestStatus::Proposed)) {
            throw NotFound::of('request');
        }
    }

    /**
     * @template T
     *
     * @param Closure(Ride, SeatRequest): T $work
     *
     * @return T
     *
     * @throws NotFound
     * @throws InputRefused when the work refuses
     */
    private function locked(string $request, Closure $work): mixed
    {
        $event = $this->repository->request($request)->event ?? throw NotFound::of('request');

        return $this->repository->lock($event, function () use ($request, $work): mixed {
            $found = $this->repository->request($request) ?? throw NotFound::of('request');

            return $work($this->repository->ride($found->ride) ?? throw NotFound::of('ride'), $found);
        });
    }
}
