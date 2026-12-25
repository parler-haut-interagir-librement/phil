<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Contract;

use Closure;
use DateTimeImmutable;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;

/**
 * Where the events, their rides, the requests and the people waiting are kept.
 *
 * Everything that changes the carpool of an event goes through `lock()`, so that two drivers never accept the same
 * passenger and a seat is never given twice. Within it, read first and change afterwards: a read gives back what is
 * stored, over a change not written yet.
 */
interface CarpoolRepository
{
    public function event(string $id): ?CarpoolEvent;

    public function addEvent(CarpoolEvent $event): void;

    /**
     * Works on an event alone, in one transaction: what the work changes, adds and removes is written at its end, and
     * nothing is when it throws.
     *
     * @template T
     *
     * @param Closure(CarpoolEvent): T $work
     *
     * @return T
     *
     * @throws NotFound when there is no such event
     */
    public function lock(string $event, Closure $work): mixed;

    /**
     * Adds to the event locked.
     */
    public function add(Ride|SeatRequest|WaitingPassenger $entity): void;

    /**
     * Removes from the event locked.
     */
    public function remove(Ride|SeatRequest|WaitingPassenger $entity): void;

    /**
     * Removes the event locked and everything it holds.
     */
    public function removeEvent(CarpoolEvent $event): void;

    /**
     * The events that ended at a moment or before it.
     *
     * @return list<string> their identifiers, the oldest first
     */
    public function endedBy(DateTimeImmutable $moment, int $limit): array;

    public function ride(string $id): ?Ride;

    /**
     * The rides of an event, the first to leave first.
     *
     * @return list<Ride>
     */
    public function rides(string $event, ?Direction $direction = null): array;

    public function countRides(string $event): int;

    /**
     * @return list<Ride>
     */
    public function ridesOf(string $driver, ?string $event = null): array;

    /**
     * The rides of an event a member asked for a seat in, or was proposed.
     *
     * @return list<Ride>
     */
    public function ridesAskedBy(string $passenger, string $event): array;

    public function request(string $id): ?SeatRequest;

    /**
     * The requests for some rides, the oldest first.
     *
     * @param list<string> $rides
     *
     * @return array<string, list<SeatRequest>> by ride; a ride nobody asked for is absent
     */
    public function requestsFor(array $rides): array;

    /**
     * The requests of a member, the oldest first.
     *
     * @return list<SeatRequest>
     */
    public function requestsOf(string $passenger, ?string $event = null, ?Direction $direction = null): array;

    public function waitingPassenger(string $id): ?WaitingPassenger;

    /**
     * Who waits for a ride to an event or from it, who came first first.
     *
     * @return list<WaitingPassenger>
     */
    public function waiting(string $event): array;

    /**
     * @return list<WaitingPassenger>
     */
    public function waitingOf(string $member, ?string $event = null): array;

    /**
     * How many wait at an event, in one direction or in both.
     */
    public function countWaiting(string $event, ?Direction $direction = null): int;
}
