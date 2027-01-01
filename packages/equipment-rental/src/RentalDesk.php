<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Phil\EquipmentRental\Contract\Accessories;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Event\RentalCancelled;
use Phil\EquipmentRental\Event\RentalConfirmed;
use Phil\EquipmentRental\Event\RentalExpired;
use Phil\EquipmentRental\Event\RentalHeld;
use Phil\EquipmentRental\Event\RentalRescheduled;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\Reservation\Interval;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Books rentals: holds, confirms, moves, extends and cancels them, each request under the lock of its equipments, all
 * the equipments or none. It also books the accessories of a resource reserved elsewhere, and follows that reservation
 * when it moves or is cancelled. The events go out once the change is saved.
 */
final readonly class RentalDesk
{
    /** How long ago a rental made at the counter may start, in seconds: the time to fill in the form. */
    private const int WALK_IN = 300;

    private RentalLock $lock;

    public function __construct(
        private RentalShop $shop,
        private Equipments $equipments,
        private Accessories $accessories,
        private Rentals $rentals,
        private RentalAvailability $availability,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
        $this->lock = new RentalLock($rentals);
    }

    /**
     * Keeps the pieces for the shop's hold time, until `confirm()`.
     *
     * @param string  $holder    who rents, by the identifier the application gives, never an e-mail address
     * @param ?string $reference what the rental goes with: an order, a reservation
     *
     * @throws UnknownRental when an equipment does not exist
     * @throws InvalidRental when a value is not one
     * @throws RentalRefused when the rental cannot be booked
     */
    public function hold(Selection $selection, Interval $interval, string $holder, ?string $reference = null): Rental
    {
        return $this->take($selection, $interval, $holder, $reference, true);
    }

    /**
     * Books at once, without a hold.
     *
     * @param string  $holder    who rents, by the identifier the application gives, never an e-mail address
     * @param ?string $reference what the rental goes with: an order, a reservation
     *
     * @throws UnknownRental when an equipment does not exist
     * @throws InvalidRental when a value is not one
     * @throws RentalRefused when the rental cannot be booked
     */
    public function book(Selection $selection, Interval $interval, string $holder, ?string $reference = null): Rental
    {
        return $this->take($selection, $interval, $holder, $reference, false);
    }

    /**
     * Confirms a hold. A hold that expired is confirmed when its pieces are still free.
     *
     * @throws UnknownRental when the rental does not exist
     * @throws InvalidRental when it is neither held nor expired, or its span is over
     * @throws RentalRefused when the pieces of an expired hold were taken in the meantime
     */
    public function confirm(string $id): Rental
    {
        $rental = $this->lock->change($id, $this->confirmed(...));
        $this->events?->dispatch(new RentalConfirmed($rental->id, $rental->reference));

        return $rental;
    }

    /**
     * Moves a rental, or changes its equipments, checked as a new one without itself. Once it left, only its end
     * changes: the renter keeps it longer, or announces an early return. A hold that expired stays so until `confirm()`.
     *
     * @param ?Selection $selection the equipments to rent instead, at their terms of today; unchanged by default
     *
     * @throws UnknownRental when the rental or an equipment does not exist
     * @throws InvalidRental when it is returned or cancelled, or the change is not one it takes
     * @throws RentalRefused when the pieces are not free
     */
    public function reschedule(string $id, Interval $interval, ?Selection $selection = null): Rental
    {
        $rental = $this->lock->change(
            $id,
            fn (Rental $rental): Rental => $this->moved($rental, $interval, $selection, true),
            $selection?->equipments() ?? [],
        );
        $this->events?->dispatch(new RentalRescheduled($rental->id, $rental->reference));

        return $rental;
    }

    /**
     * Frees the pieces of a rental that did not leave. A deposit held stays held: `RentalDeposits::release()` frees it.
     *
     * @throws UnknownRental when the rental does not exist
     * @throws InvalidRental when it left already or is closed
     */
    public function cancel(string $id): Rental
    {
        $rental = $this->lock->change($id, fn (Rental $rental): Rental => $rental->cancel($this->clock->now()));
        $this->events?->dispatch(new RentalCancelled($rental->id, $rental->reference));

        return $rental;
    }

    /**
     * Marks the holds whose moment has come as expired, at most `$limit` at once.
     *
     * @return int how many expired
     */
    public function expireHolds(int $limit = 500): int
    {
        $expired = 0;
        $now = $this->clock->now();

        foreach ($this->rentals->expiredHolds($now, $limit) as $held) {
            $rental = $this->lock->change(
                $held->id,
                static fn (Rental $rental): Rental => RentalStatus::Held === $rental->status && !$rental->isLive($now) ? $rental->expire($now) : $rental,
            );

            // The very moment given above: another worker that expired it first has sent the event already.
            if (RentalStatus::Expired === $rental->status && $now === $rental->closedAt) {
                $this->events?->dispatch(new RentalExpired($rental->id, $rental->reference));
                ++$expired;
            }
        }

        return $expired;
    }

    /**
     * Books the accessories of a resource reserved elsewhere, for the span of its reservation: those required, and
     * those chosen among the others. The shop's hours and rules are left out: the resource has its own. Called twice
     * for the same reservation — a message delivered again —, it gives the rental already made; one still held is
     * confirmed when it is asked for without a hold.
     *
     * @param string       $resource  the resource reserved, as `EquipmentCatalog::attach()` named it
     * @param string       $reference its reservation, which `confirmFor()`, `rescheduleFor()` and `cancelFor()` follow
     * @param list<string> $chosen    the equipments chosen among the accessories that are not required
     * @param bool         $hold      whether they are held, as the reservation is, rather than booked
     *
     * @return ?Rental `null` when the resource has no accessory to book
     *
     * @throws UnknownRental when an equipment does not exist
     * @throws InvalidRental when a value is not one, or the choice is not among the accessories
     * @throws RentalRefused when an accessory is not free
     */
    public function bookAccessories(string $resource, string $reference, Interval $interval, string $holder, array $chosen = [], bool $hold = false): ?Rental
    {
        $lines = [];
        $offered = [];

        foreach ($this->accessories->of($resource) as $accessory) {
            $offered[] = $accessory->equipment;

            if ($accessory->required || \in_array($accessory->equipment, $chosen, true)) {
                $lines[] = new RentalLine($accessory->equipment, $accessory->quantity);
            }
        }

        if ([] !== array_diff($chosen, $offered)) {
            throw InvalidRental::because('An equipment chosen is not among the accessories of the resource.');
        }

        return [] === $lines ? null : $this->take(new Selection($lines), $interval, $holder, $reference, $hold, false);
    }

    /**
     * Confirms the holds that go with a reservation, once it is confirmed: all of them or none. When they all expired
     * and none was ever confirmed, the last one is, if its pieces are still free.
     *
     * @return list<Rental> those confirmed
     *
     * @throws InvalidRental when the span of one is over
     * @throws RentalRefused when the pieces of an expired hold were taken in the meantime
     */
    public function confirmFor(string $reference): array
    {
        $rentals = $this->follow($this->following($reference), $this->confirmed(...), RentalStatus::Held, RentalStatus::Expired);

        foreach ($rentals as $rental) {
            $this->events?->dispatch(new RentalConfirmed($rental->id, $reference));
        }

        return $rentals;
    }

    /**
     * Moves the rentals that go with a reservation to its new span: all of them or none. Those that left already are
     * not moved. A hold that expired keeps no piece: it moves without a check, so that `confirmFor()` checks the new span.
     *
     * @return list<Rental> those moved
     *
     * @throws InvalidRental when the span is longer than a rental lasts
     * @throws RentalRefused when an equipment is not free then
     */
    public function rescheduleFor(string $reference, Interval $interval): array
    {
        $rentals = $this->follow(
            $this->following($reference),
            fn (Rental $rental): Rental => $rental->isLive($this->clock->now()) ? $this->moved($rental, $interval, null, false) : $rental->reschedule($this->shop->interval($interval)),
            RentalStatus::Held,
            RentalStatus::Confirmed,
            RentalStatus::Expired,
        );

        foreach ($rentals as $rental) {
            $this->events?->dispatch(new RentalRescheduled($rental->id, $reference));
        }

        return $rentals;
    }

    /**
     * Cancels the rentals that go with a reservation. Those that left already stay out until they come back.
     *
     * @return list<Rental> those cancelled
     */
    public function cancelFor(string $reference): array
    {
        $rentals = $this->follow(
            $this->rentals->ofReference($reference),
            fn (Rental $rental): Rental => $rental->cancel($this->clock->now()),
            RentalStatus::Held,
            RentalStatus::Confirmed,
        );

        foreach ($rentals as $rental) {
            $this->events?->dispatch(new RentalCancelled($rental->id, $reference));
        }

        return $rentals;
    }

    /**
     * Removes the rentals closed and settled before a moment, with their holders, notes and photos' identifiers, at
     * most `$limit` at once. The application then deletes the photos of those given back.
     *
     * @return list<Rental> those removed
     *
     * @throws InvalidRental when the moment is less than 30 days ago, while a turnaround may still be running
     */
    public function forget(DateTimeImmutable $before, int $limit = 500): array
    {
        if ($before > $this->clock->now()->sub(new DateInterval(\sprintf('PT%dM', Equipment::MAX_MINUTES)))) {
            throw InvalidRental::because('A rental is kept for at least 30 days after it is closed.');
        }

        $rentals = $this->rentals->settledBefore($before, $limit);

        foreach ($rentals as $rental) {
            $this->rentals->remove($rental->id);
        }

        return $rentals;
    }

    /**
     * @param bool $rules whether the shop's hours and rules are checked; an accessory follows its resource's instead,
     *                    and is booked once per reservation
     */
    private function take(Selection $selection, Interval $interval, string $holder, ?string $reference, bool $hold, bool $rules = true): Rental
    {
        $interval = $this->shop->interval($interval);

        [$rental, $new] = $this->rentals->exclusively($selection->equipments(), function () use ($selection, $interval, $holder, $reference, $hold, $rules): array {
            $now = $this->clock->now();
            $made = $rules || null === $reference ? null : array_find(
                $this->rentals->ofReference($reference),
                static fn (Rental $rental): bool => $rental->isLive($now) && $rental->interval->from === $interval->from && $rental->interval->until === $interval->until && $rental->selection()->equals($selection),
            );

            if ($made instanceof Rental) {
                if ($hold || RentalStatus::Held !== $made->status) {
                    return [$made, false];
                }

                $made = $this->confirmed($made);
                $this->rentals->save($made);

                return [$made, true];
            }

            $this->assertNotOver($interval, $now);
            $this->assertAllowed($this->availability->check($selection, $interval, null, $rules, $this->askedAt($interval, $now)));
            $rental = new Rental(
                Uuid::v7()->toRfc4122(),
                $holder,
                $interval,
                $this->terms($selection),
                $hold ? RentalStatus::Held : RentalStatus::Confirmed,
                $now,
                $hold ? $now->add(new DateInterval(\sprintf('PT%dM', $this->shop->holdMinutes))) : null,
                $reference,
            );
            $this->rentals->save($rental);

            return [$rental, true];
        });

        if ($new) {
            $this->events?->dispatch($hold ? new RentalHeld($rental->id, $reference) : new RentalConfirmed($rental->id, $reference));
        }

        return $rental;
    }

    private function confirmed(Rental $rental): Rental
    {
        $now = $this->clock->now();
        $confirmed = $rental->confirm();
        $this->assertNotOver($rental->interval, $now);

        if (!$rental->isLive($now)) {
            $this->assertAllowed($this->availability->check($rental->selection(), $rental->interval, $rental->id, false));
        }

        return $confirmed;
    }

    private function moved(Rental $rental, Interval $interval, ?Selection $selection, bool $rules): Rental
    {
        $interval = $this->shop->interval($interval);
        $moved = $rental->reschedule($interval, $selection instanceof Selection ? $this->terms($selection) : null);
        $now = $this->clock->now();
        $this->assertNotOver($interval, $now);
        $this->assertAllowed(RentalStatus::Out === $rental->status
            ? $this->extension($rental, $interval)
            : $this->availability->check($moved->selection(), $interval, $rental->id, $rules, $this->askedAt($interval, $now)));

        return $moved;
    }

    /**
     * The moment a request is made: its start, when that was a moment ago.
     */
    private function askedAt(Interval $interval, DateTimeImmutable $now): DateTimeImmutable
    {
        $late = $now->getTimestamp() - $interval->from;

        return $late > 0 && $late <= self::WALK_IN ? $interval->start : $now;
    }

    /**
     * Whether a rental out can end at another moment: nobody waits for the pieces still out over the time added. Its
     * rules count from the moment it was booked, since it started in the past; one it did not follow already — an
     * accessory keeps the hours of its room, another rental was moved further ahead — does not keep it from being
     * extended.
     */
    private function extension(Rental $rental, Interval $interval): RentalDecision
    {
        $asked = min($rental->createdAt, $interval->start);
        $before = $this->availability->follows($rental->interval, $asked);
        $rules = new RentalDecision(array_values(array_filter(
            $this->availability->follows($interval, $asked)->refusals,
            static fn (RentalRefusal $refusal): bool => !$before->has($refusal->violation->code),
        )));

        return new RentalDecision([...$rules->refusals, ...$this->availability->extension($rental, $interval)->refusals]);
    }

    /**
     * @return non-empty-list<RentedLine>
     *
     * @throws UnknownRental when an equipment does not exist
     */
    private function terms(Selection $selection): array
    {
        $lines = [];

        foreach ($selection->lines as $line) {
            $equipment = $this->equipments->get($line->equipment) ?? throw UnknownRental::equipment();
            $lines[] = new RentedLine($line->equipment, $line->quantity, $equipment->deposit, $equipment->lateFee);
        }

        return $lines;
    }

    /**
     * The rentals that follow a reservation: those that keep their pieces and did not leave; when there are none and none
     * ever left, the last hold that expired, the only one still worth confirming.
     *
     * @return list<Rental>
     */
    private function following(string $reference): array
    {
        $now = $this->clock->now();
        $rentals = $this->rentals->ofReference($reference);
        $live = array_values(array_filter($this->withStatus($rentals, RentalStatus::Held, RentalStatus::Confirmed), static fn (Rental $rental): bool => $rental->isLive($now)));

        return [] !== $live || [] !== $this->withStatus($rentals, RentalStatus::Out, RentalStatus::Returned)
            ? $live
            : \array_slice($this->withStatus($rentals, RentalStatus::Held, RentalStatus::Expired), -1);
    }

    /**
     * Changes the rentals in one of these states, read again under the lock: one confirmed, cancelled or handed over in
     * the meantime is left as it is, and is not given back.
     *
     * @param list<Rental>            $rentals
     * @param Closure(Rental): Rental $work
     *
     * @return list<Rental> those changed
     */
    private function follow(array $rentals, Closure $work, RentalStatus ...$statuses): array
    {
        $changed = [];
        $this->lock->changeAll($this->withStatus($rentals, ...$statuses), static function (Rental $rental) use ($work, $statuses, &$changed): Rental {
            return \in_array($rental->status, $statuses, true) ? $changed[] = $work($rental) : $rental;
        });

        return $changed;
    }

    /**
     * @param list<Rental> $rentals
     *
     * @return list<Rental>
     */
    private function withStatus(array $rentals, RentalStatus ...$statuses): array
    {
        return array_values(array_filter($rentals, static fn (Rental $rental): bool => \in_array($rental->status, $statuses, true)));
    }

    private function assertNotOver(Interval $interval, DateTimeImmutable $now): void
    {
        if ($interval->until <= $now->getTimestamp()) {
            throw InvalidRental::because('The span of the rental is over.');
        }
    }

    private function assertAllowed(RentalDecision $decision): void
    {
        if (!$decision->allowed()) {
            throw new RentalRefused($decision);
        }
    }
}
