<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Application;

use DateTimeImmutable;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Contract\PublishedSessions;
use Phil\ConventionBundle\Domain\Event\GameMasterWithdrew;
use Phil\ConventionBundle\Domain\Event\PaidSeatReleased;
use Phil\ConventionBundle\Domain\Event\ReleaseReason;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\Exception\ProgrammeConflict;
use Phil\ConventionBundle\Domain\Exception\UnknownItem;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;
use Phil\Reservation\Bookable;
use Phil\Reservation\Booking;
use Phil\Reservation\BookingRequest;
use Phil\Reservation\Exception\InvalidInterval;
use Phil\Reservation\Interval;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * The programme of a convention: its rooms and their tables, its slots, the sessions scheduled in them, and the people
 * signed up to play or to run a table.
 *
 * The tables of a room are a resource of phil/reservation, booked by the sessions of each slot; so is each person, who
 * holds one seat at a time. A session that needs more tables than are free, or a sign-up that would seat someone twice
 * at once, is refused with a `ProgrammeConflict` that names the sessions it clashes with.
 *
 * A player without a table asked for is seated at the table with the fewest players, so tables reach their minimum
 * together; a full session puts them on its waiting list, served in order as seats free up.
 *
 * A transaction alone does not stop two sign-ups for the last seat from both reading it free, on a database that does
 * not lock what it reads. With a lock factory, each change that reads seats then takes one runs under locks held until
 * its transaction is committed: the room's to schedule a session or remove the room, the slot's to schedule a session
 * or remove the slot, the session's to sign up, withdraw or cancel, the refund's to handle it once, and the
 * person's for the one who takes a seat. Locks are taken refund first, then session or room, then slot or person, so two
 * changes never wait on each other. The store of the factory must be shared by every server.
 *
 * Given an event dispatcher, it tells the application, once a change is committed, of a paid seat given up
 * (`PaidSeatReleased`) and of a game master who left a table (`GameMasterWithdrew`).
 */
final readonly class Programme
{
    public const string LOCK_PREFIX = 'phil_convention.';

    /**
     * Seconds a lock lives if the process holding it dies; a change reads and writes a few rows.
     */
    public const float LOCK_TTL = 30.0;

    public function __construct(
        private ProgrammeStore $store,
        private ClockInterface $clock,
        private ?LockFactory $locks = null,
        private ?EventDispatcherInterface $events = null,
        private ?PublishedSessions $published = null,
    ) {
    }

    /**
     * @param int         $tables the tables it holds
     * @param string|null $venue  the identifier of the calendar's venue it is in
     */
    public function addRoom(string $name, int $tables, ?string $venue = null): Room
    {
        $room = new Room($this->id(), $name, $tables, $venue);
        $this->store->saveRoom($room);

        return $room;
    }

    /**
     * Removes a room no session uses.
     */
    public function removeRoom(string $id): void
    {
        $this->locked(['room.'.$id], function () use ($id): void {
            $this->room($id);

            if ([] !== $this->store->sessionsWhere(room: $id)) {
                throw InvalidProgramme::because('A room is removed once no session uses it.');
            }

            $this->store->removeRoom($id);
        });
    }

    public function addSlot(string $name, DateTimeImmutable $start, DateTimeImmutable $end): Slot
    {
        try {
            $interval = new Interval($start, $end);
        } catch (InvalidInterval $invalidInterval) {
            throw InvalidProgramme::because($invalidInterval->getMessage());
        }

        $slot = new Slot($this->id(), $name, $interval);
        $this->store->saveSlot($slot);

        return $slot;
    }

    /**
     * Removes a slot no session uses.
     */
    public function removeSlot(string $id): void
    {
        $this->locked(['slot.'.$id], function () use ($id): void {
            $this->slot($id);

            if ([] !== $this->store->sessionsWhere(slot: $id)) {
                throw InvalidProgramme::because('A slot is removed once no session uses it.');
            }

            $this->store->removeSlot($id);
        });
    }

    /**
     * Schedules a session in a slot and a room that has the tables free at that time, those of overlapping slots
     * counted. A session with a fee sells its seats to players; one imported keeps the reference of its source.
     *
     * @throws ProgrammeConflict when the room has too few tables free
     * @throws UnknownItem       when the slot or the room is not in the programme
     */
    public function schedule(string $title, string $slot, string $room, int $tables = 1, int $minSeats = 1, int $maxSeats = 6, ?string $language = null, ?Fee $fee = null, ?string $source = null): Session
    {
        return $this->locked(['room.'.$room, 'slot.'.$slot], function () use ($title, $slot, $room, $tables, $minSeats, $maxSeats, $language, $fee, $source): Session {
            $session = new Session($this->id(), $title, $slot, $room, $tables, $minSeats, $maxSeats, $language, null, $fee, $source);
            $at = $this->slot($slot)->interval;
            $place = $this->room($room);
            $bookable = new Bookable(capacity: $place->tables, timezone: $at->start->getTimezone());
            $bookings = [];

            foreach ($this->store->sessionsWhere(room: $room) as $other) {
                $bookings[] = new Booking($other->id, $this->slot($other->slot)->interval, $other->tables);
            }

            $decision = $bookable->check(new BookingRequest($at, $this->clock->now(), $tables), $bookings);

            if (!$decision->allowed()) {
                throw ProgrammeConflict::roomFull($room, $bookable->free($at, $bookings), $decision->conflicts);
            }

            $this->store->saveSession($session);

            return $session;
        });
    }

    /**
     * Cancels a session and its sign-ups, each paid seat told as released. Its event in the calendar, if it is
     * published, stays there marked cancelled; call `ProgrammeCalendar::unpublish()` first to remove it instead.
     */
    public function cancelSession(string $id): void
    {
        $released = $this->locked(['session.'.$id], function () use ($id): array {
            $session = $this->session($id);
            $released = [];

            foreach ($this->store->signUpsOf($id) as $signUp) {
                $released[] = $this->released($session, $signUp, ReleaseReason::SessionCancelled);
            }

            $this->published?->cancel($session);
            $this->store->removeSession($id);

            return $released;
        });

        $this->dispatch(...$released);
    }

    /**
     * Signs a person up for a session: to play, seated at the table asked for or at the one with the fewest players,
     * else on the waiting list; or to run a table, the one asked for or the first without a game master.
     *
     * A player of a paid session signs up through the order that paid the seat; a game master, or a player of a free
     * session, never with one.
     *
     * @param int|null    $table the table asked for, from 1
     * @param string|null $order the number of the order that paid the seat
     *
     * @throws ProgrammeConflict when the person is already signed up, holds a seat at that time, or no table needs a
     *                           game master
     * @throws UnknownItem       when the session is not in the programme
     * @throws InvalidProgramme  when the table asked for is not one of the session, or the order is missing or not
     *                           expected
     */
    public function signUp(string $session, string $person, Role $role = Role::Player, ?int $table = null, ?string $order = null): SignUp
    {
        return $this->locked(['session.'.$session, $this->personLock($person)], function () use ($session, $person, $role, $table, $order): SignUp {
            $game = $this->session($session);

            if ((Role::Player === $role && $game->isPaid()) !== (null !== $order)) {
                throw InvalidProgramme::because($game->isPaid() ? 'A player of a paid session signs up through the order that paid the seat; a game master pays nothing.' : 'A free session takes no order.');
            }

            if (null !== $table && ($table < 1 || $table > $game->tables)) {
                throw InvalidProgramme::because(\sprintf('The session runs at tables 1 to %d.', $game->tables));
            }

            $mine = $this->store->signUpsOfPerson($person);

            if (array_any($mine, static fn (SignUp $signUp): bool => $signUp->session === $game->id)) {
                throw ProgrammeConflict::alreadySignedUp($game->id);
            }

            $busy = $this->busy($mine, $this->slot($game->slot)->interval);

            if ([] !== $busy) {
                throw ProgrammeConflict::personBusy($busy);
            }

            $seats = $this->seats($session);
            $seat = Role::GameMaster === $role ? $this->gameMasterTable($seats, $table) : $this->playerTable($seats, $table);
            $signUp = new SignUp($this->id(), $game->id, $person, $role, $seat, $table, $this->clock->now(), $order);
            $this->store->saveSignUp($signUp);

            return $signUp;
        });
    }

    /**
     * Withdraws a sign-up. The seat a player leaves goes to the first on the waiting list who asked for that table or
     * for none and holds no other seat at that time. A paid seat is told as released, unless its order was refunded; a
     * game master's table is told as left.
     *
     * @return SignUp|null the sign-up seated in their place
     */
    public function withdraw(string $signUp, ReleaseReason $reason = ReleaseReason::Withdrawn): ?SignUp
    {
        $session = ($this->store->signUp($signUp) ?? throw UnknownItem::of('sign-up', $signUp))->session;
        $told = [];

        $seated = $this->locked(['session.'.$session], function (callable $lock) use ($signUp, $reason, &$told): ?SignUp {
            $leaving = $this->store->signUp($signUp) ?? throw UnknownItem::of('sign-up', $signUp);

            return $this->leave($leaving, $reason, $lock, $told);
        });

        $this->dispatch(...$told);

        return $seated;
    }

    /**
     * Withdraws the seats of an order that a refund paid back, in the order they were taken, each only while what is
     * left of the refund, in its currency, covers its whole fee. A refund is handled once: received again, it withdraws
     * nothing.
     *
     * @param string $refund the identifier of the refund
     *
     * @return list<SignUp> the sign-ups withdrawn
     *
     * @phpstan-impure
     */
    public function refund(string $refund, string $order, int $minorUnits, string $currency): array
    {
        $paid = $this->store->signUpsOfOrder($order);

        if ([] === $paid) {
            return [];
        }

        $sessions = array_map(static fn (SignUp $signUp): string => 'session.'.$signUp->session, $paid);
        // One order for everyone, so that two refunds never wait on each other.
        sort($sessions);

        return $this->locked(['refund.'.$refund, ...$sessions], function (callable $lock) use ($refund, $order, $paid, $minorUnits, $currency): array {
            if (!$this->store->recordRefund($refund, $order)) {
                return [];
            }

            $left = $minorUnits;
            $withdrawn = [];

            foreach ($paid as $seen) {
                // Read again under the lock: it may have been withdrawn, or seated, meanwhile.
                $signUp = $this->store->signUp($seen->id);

                if (!$signUp instanceof SignUp) {
                    continue;
                }

                $fee = $this->session($signUp->session)->fee;

                if (!$fee instanceof Fee || $fee->currency !== $currency || $fee->minorUnits > $left) {
                    continue;
                }

                // A paid seat is a player's, and its refund is what the application would be told to do: nothing to tell.
                $told = [];
                $this->leave($signUp, ReleaseReason::Refunded, $lock, $told);
                $left -= $fee->minorUnits;
                $withdrawn[] = $signUp;
            }

            return $withdrawn;
        });
    }

    /**
     * The tables of a session as they stand, and its waiting list.
     */
    public function seats(string $session): SessionSeats
    {
        $game = $this->session($session);
        $masters = [];
        $players = [];
        $waiting = [];

        foreach ($this->store->signUpsOf($game->id) as $signUp) {
            if (null === $signUp->table) {
                $waiting[] = $signUp;
            } elseif (Role::GameMaster === $signUp->role) {
                $masters[$signUp->table] = $signUp->person;
            } else {
                $players[$signUp->table][] = $signUp->person;
            }
        }

        $tables = [];

        for ($number = 1; $number <= $game->tables; ++$number) {
            $seated = $players[$number] ?? [];
            $tables[] = new TableSeats($number, $masters[$number] ?? null, $seated, max(0, $game->maxSeats - \count($seated)), \count($seated) >= $game->minSeats);
        }

        return new SessionSeats($game, $tables, $waiting);
    }

    /**
     * A person's sign-ups, by the start of their slot.
     *
     * @return list<SignUp>
     */
    public function programmeOf(string $person): array
    {
        $starts = [];

        foreach ($this->store->signUpsOfPerson($person) as $signUp) {
            $starts[] = [$this->slot($this->session($signUp->session)->slot)->interval->from, $signUp];
        }

        usort($starts, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($starts, 1);
    }

    /**
     * The sign-ups an order paid, seated or waiting, in the order they were made.
     *
     * @return list<SignUp>
     */
    public function paidBy(string $order): array
    {
        return $this->store->signUpsOfOrder($order);
    }

    public function room(string $id): Room
    {
        return $this->store->room($id) ?? throw UnknownItem::of('room', $id);
    }

    public function slot(string $id): Slot
    {
        return $this->store->slot($id) ?? throw UnknownItem::of('slot', $id);
    }

    public function session(string $id): Session
    {
        return $this->store->session($id) ?? throw UnknownItem::of('session', $id);
    }

    /**
     * Removes a sign-up, and seats in its place the first of the waiting list who may take it.
     *
     * @param callable(string): void $lock
     * @param list<object|null>      $told what to tell once the change is committed, added to
     *
     * @return SignUp|null the sign-up seated in its place
     */
    private function leave(SignUp $leaving, ReleaseReason $reason, callable $lock, array &$told): ?SignUp
    {
        $game = $this->session($leaving->session);
        $this->store->removeSignUp($leaving->id);

        if (ReleaseReason::Refunded !== $reason) {
            $told[] = $this->released($game, $leaving, $reason);
        }

        if (Role::GameMaster === $leaving->role) {
            foreach ($this->seats($game->id)->tables as $table) {
                if ($table->number === $leaving->table) {
                    $told[] = new GameMasterWithdrew($game->id, $table->number, $leaving->person, $table->players);
                }
            }

            return null;
        }

        if (null === $leaving->table) {
            return null;
        }

        $interval = $this->slot($game->slot)->interval;

        foreach ($this->store->signUpsOf($leaving->session) as $waiting) {
            if ($waiting->isSeated() || (null !== $waiting->asked && $waiting->asked !== $leaving->table)) {
                continue;
            }

            $lock($this->personLock($waiting->person));

            if ([] === $this->busy($this->store->signUpsOfPerson($waiting->person), $interval)) {
                $seated = $waiting->seatAt($leaving->table);
                $this->store->saveSignUp($seated);

                return $seated;
            }
        }

        return null;
    }

    /**
     * The sessions a person holds a seat in, or runs a table of, at a time overlapping the interval.
     *
     * @param list<SignUp> $signUps the person's
     *
     * @return list<string>
     */
    private function busy(array $signUps, Interval $interval): array
    {
        $bookings = [];

        foreach ($signUps as $signUp) {
            if ($signUp->isSeated()) {
                $bookings[] = new Booking($signUp->session, $this->slot($this->session($signUp->session)->slot)->interval);
            }
        }

        return new Bookable()->check(new BookingRequest($interval, $this->clock->now()), $bookings)->conflicts;
    }

    private function gameMasterTable(SessionSeats $seats, ?int $table): int
    {
        foreach ($seats->tables as $seat) {
            if (null === $seat->gameMaster && (null === $table || $table === $seat->number)) {
                return $seat->number;
            }
        }

        throw ProgrammeConflict::noGameMasterSeat($seats->session->id);
    }

    private function playerTable(SessionSeats $seats, ?int $table): ?int
    {
        $best = null;

        foreach ($seats->tables as $seat) {
            if (0 === $seat->free || (null !== $table && $table !== $seat->number)) {
                continue;
            }

            if (!$best instanceof TableSeats || \count($seat->players) < \count($best->players)) {
                $best = $seat;
            }
        }

        return $best?->number;
    }

    /**
     * Runs the work in a transaction of the store, under the locks named, and under any the work takes with the
     * callable it is given; all are released once the transaction is over.
     *
     * @template T
     *
     * @param list<string>                        $names
     * @param callable(callable(string): void): T $work
     *
     * @return T
     */
    private function locked(array $names, callable $work): mixed
    {
        $held = [];
        $lock = function (string $name) use (&$held): void {
            // A lock taken twice by one change would wait on itself.
            if (!$this->locks instanceof LockFactory || isset($held[$name])) {
                return;
            }

            $acquired = $this->locks->createLock(self::LOCK_PREFIX.$name, self::LOCK_TTL);
            $acquired->acquire(true);
            $held[$name] = $acquired;
        };

        try {
            foreach ($names as $name) {
                $lock($name);
            }

            return $this->store->transactional(static fn (): mixed => $work($lock));
        } finally {
            foreach (array_reverse($held) as $acquired) {
                $acquired->release();
            }
        }
    }

    /**
     * Null for a seat no order paid.
     */
    private function released(Session $session, SignUp $signUp, ReleaseReason $reason): ?PaidSeatReleased
    {
        return null === $signUp->order || !$session->fee instanceof Fee ? null : new PaidSeatReleased($signUp, $signUp->order, $session->fee, $reason);
    }

    /**
     * Told once the change is committed, so that a listener reads the programme as it now stands. The change cannot be
     * made again to tell the rest: a listener that fails stops no other event, and the first failure is thrown last.
     */
    private function dispatch(?object ...$events): void
    {
        $failure = null;

        foreach ($events as $event) {
            if (null === $event) {
                continue;
            }

            try {
                $this->events?->dispatch($event);
            } catch (Throwable $throwable) {
                $failure ??= $throwable;
            }
        }

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }

    /**
     * Hashed: a person is the application's own reference, which may say who they are, and the lock store keeps names.
     */
    private function personLock(string $person): string
    {
        return 'person.'.hash('sha256', $person);
    }

    private function id(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
