<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Closure;
use DateTimeImmutable;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Event\PiecesReturned;
use Phil\EquipmentRental\Event\RentalHandedOver;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\Reservation\Violation;
use Phil\Reservation\ViolationCode;
use Phil\Stockroom\Exception\UnknownStock;
use Phil\Stockroom\Item;
use Phil\Stockroom\ItemCondition;
use Phil\Stockroom\Place;
use Phil\Stockroom\Stockroom;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The counter: what to gather for a rental, the pieces handed over and those taken back, each written to the journal
 * of the stockroom under the rental's identifier. Everything is checked before the first piece moves.
 */
final readonly class RentalCounter
{
    private RentalLock $lock;

    public function __construct(
        private Equipments $equipments,
        private Rentals $rentals,
        private RentalAvailability $availability,
        private Stockroom $stockroom,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
        $this->lock = new RentalLock($rentals);
    }

    /**
     * What to gather before a rental leaves, and the containers to find it in, as they stand now.
     *
     * @return list<PreparationLine>
     *
     * @throws UnknownRental when the rental or one of its equipments does not exist
     */
    public function preparation(string $id): array
    {
        $lines = [];

        foreach ($this->lock->rental($id)->lines as $line) {
            $equipment = $this->equipment($line->equipment);
            $sources = [];
            $available = 0;

            foreach ($equipment->items as $itemId) {
                $item = $this->stockroom->item($itemId);

                if ($item instanceof Item && $item->condition->mayLeave()) {
                    array_push($sources, ...$this->stockroom->sources($item));
                    $available += $this->stockroom->available($itemId);
                }
            }

            $lines[] = new PreparationLine($equipment->id, $equipment->name, $line->quantity, $sources, max(0, $available - $equipment->setAside));
        }

        return $lines;
    }

    /**
     * The rentals to prepare: confirmed, not collected, and starting in a span.
     *
     * @return list<Rental> by start
     */
    public function toPrepare(Interval $span, int $limit = 100): array
    {
        return $this->rentals->starting($span, $limit);
    }

    /**
     * The rentals whose pieces should be back by now.
     *
     * @return list<Rental> the longest overdue first
     */
    public function overdue(int $limit = 100): array
    {
        return $this->rentals->overdue($this->clock->now(), $limit);
    }

    /**
     * Hands the pieces of a confirmed rental to its renter. Those not picked by hand are taken in the order of the
     * equipment's items, those in their turnaround last, never among the pieces set aside: only a choice made by hand
     * takes these. It may leave before its start when its pieces are free until then.
     *
     * @param list<PickedPiece> $picked             the units scanned or the pieces chosen: for an equipment, all its
     *                                              pieces or none
     * @param bool              $turnaroundAccepted whether pieces leave before their turnaround is finished, as
     *                                              `turnaroundPending()` lists them
     *
     * @throws UnknownRental when the rental or one of its equipments does not exist
     * @throws InvalidRental when it is not confirmed, its span is over, its deposit is not held, or the pieces picked are
     *                       not those of its equipments
     * @throws RentalRefused when the pieces are not in the stockroom, are promised to someone else before its start, or
     *                       are still in their turnaround
     */
    public function handOver(string $id, array $picked = [], bool $turnaroundAccepted = false): Rental
    {
        $rental = $this->lock->change($id, function (Rental $rental) use ($picked, $turnaroundAccepted): Rental {
            $now = $this->clock->now();
            $this->assertMayLeave($rental, $now);
            $handed = $this->pick($rental, $picked, $now);
            $pending = $turnaroundAccepted ? [] : $this->notReady($rental, $picked, $now);

            if ([] !== $pending) {
                throw new RentalRefused(new RentalDecision($pending));
            }

            $out = $rental->handOver($handed, $now);
            $holder = Place::holder($rental->id);

            foreach ($handed as $piece) {
                $this->stockroom->issue($piece->item, $holder, $piece->quantity, null, $rental->id, $piece->evidence->note);
            }

            return $out;
        });
        $this->events?->dispatch(new RentalHandedOver($rental->id, $rental->reference));

        return $rental;
    }

    /**
     * The equipments of a rental whose pieces would leave now before their turnaround is finished, each with when the
     * last piece is ready: what to warn of before `handOver()`.
     *
     * @param list<PickedPiece> $picked those chosen by hand, as for `handOver()`
     *
     * @return list<RentalRefusal>
     *
     * @throws UnknownRental when the rental or one of its equipments does not exist
     */
    public function turnaroundPending(string $id, array $picked = []): array
    {
        return $this->notReady($this->lock->rental($id), $picked, $this->clock->now());
    }

    /**
     * Takes back the pieces counted, some or all: the rest stays out. Pieces in good condition go back to the container
     * named or to their item's home; damaged ones as well, and are not offered until they are repaired — a unit is
     * marked so in the stockroom, pieces counted as a quantity are set aside —; lost ones are written off.
     *
     * @param list<CountedPiece> $counted
     * @param ?int               $seen    how many pieces of `Rental::$returned` the person counting knew of: the same count
     *                                    sent twice is then refused, not taken for the rest
     *
     * @throws UnknownRental when the rental or an equipment does not exist
     * @throws UnknownStock  when the container does not exist
     * @throws InvalidRental when it is not out, nothing or more than what is out is counted, others came
     *                       back since `$seen`, or an item has no home and no container is named
     */
    public function takeBack(string $id, array $counted, ?string $container = null, ?int $seen = null): Rental
    {
        return $this->back($id, static function (Rental $rental) use ($counted, $seen): array {
            if (null !== $seen && $seen !== \count($rental->returned)) {
                throw InvalidRental::because('Pieces came back in the meantime: count those still out again.');
            }

            return $counted;
        }, $container);
    }

    /**
     * Writes off every piece still out: it is not coming back.
     *
     * @throws UnknownRental when the rental does not exist
     * @throws InvalidRental when it is not out
     */
    public function writeOff(string $id, Evidence $evidence = new Evidence()): Rental
    {
        return $this->back($id, static fn (Rental $rental): array => array_map(
            static fn (HandedPiece $piece): CountedPiece => new CountedPiece($piece->item, $piece->quantity, PieceCondition::Lost, $evidence),
            $rental->outstanding(),
        ), null);
    }

    /**
     * @param Closure(Rental): list<CountedPiece> $counting
     */
    private function back(string $id, Closure $counting, ?string $container): Rental
    {
        $rental = $this->lock->change($id, function (Rental $rental) use ($counting, $container): Rental {
            $now = $this->clock->now();
            $returned = $this->count($rental, $counting($rental), $now);
            $back = $rental->takeBack($returned, $now);
            $homes = $this->homes($returned, $container);
            $holder = Place::holder($rental->id);

            foreach ($returned as $piece) {
                if (PieceCondition::Lost === $piece->condition) {
                    $this->stockroom->lose($piece->item, $holder, $piece->quantity, $rental->id, $piece->evidence->note);

                    continue;
                }

                $this->stockroom->giveBack($piece->item, $holder, $piece->quantity, $homes[$piece->item] ?? null, $rental->id, $piece->evidence->note);

                if (PieceCondition::Damaged === $piece->condition) {
                    $this->keepIn($piece);
                }
            }

            return $back;
        });
        $this->events?->dispatch(new PiecesReturned($rental->id, RentalStatus::Returned === $rental->status, $rental->reference));

        return $rental;
    }

    /**
     * @throws InvalidRental when its span is over or its deposit is not held
     * @throws RentalRefused when it leaves early and its pieces are promised to someone else before its start
     */
    private function assertMayLeave(Rental $rental, DateTimeImmutable $now): void
    {
        if (RentalStatus::Confirmed !== $rental->status) {
            throw InvalidRental::because(\sprintf('A rental %s is not handed over.', $rental->status->value));
        }

        if ($rental->interval->until <= $now->getTimestamp()) {
            throw InvalidRental::because('The span of the rental is over: move it before handing it over.');
        }

        if ($rental->deposit() instanceof Money && null === $rental->depositReference) {
            throw InvalidRental::because('The deposit of the rental is not held yet.');
        }

        $refusals = [];

        foreach ($rental->lines as $line) {
            $start = $rental->interval->from - $this->equipment($line->equipment)->preparationMinutes * 60;

            if ($now->getTimestamp() >= $start) {
                continue;
            }

            $early = Interval::ofTimestamps($now->getTimestamp(), $rental->interval->from, $rental->interval->start->getTimezone());
            $free = $this->availability->free($line->equipment, $early, $rental->id, turnarounds: false);

            if ($free < $line->quantity) {
                $refusals[] = new RentalRefusal(new Violation(ViolationCode::Full, ['free' => $free]), $line->equipment);
            }
        }

        if ([] !== $refusals) {
            throw new RentalRefused(new RentalDecision($refusals));
        }
    }

    /**
     * The pieces of each line: those picked by hand, else the first ones there.
     *
     * @param list<PickedPiece> $picked
     *
     * @return non-empty-list<HandedPiece>
     *
     * @throws InvalidRental when the pieces picked are not those of the lines
     * @throws RentalRefused when there are not enough pieces
     */
    private function pick(Rental $rental, array $picked, DateTimeImmutable $now): array
    {
        $handed = [];
        $refusals = [];
        $used = 0;

        foreach ($rental->lines as $line) {
            $equipment = $this->equipment($line->equipment);
            $chosen = $this->pickedOf($equipment, $picked);
            $used += \count($chosen);
            $pieces = [] === $chosen ? $this->firstOnes($equipment, $line->quantity, $this->turning($equipment, $now)[0]) : $this->chosen($equipment, $line->quantity, $chosen);
            $found = array_sum(array_map(static fn (HandedPiece $piece): int => $piece->quantity, $pieces));

            if ($found < $line->quantity) {
                $refusals[] = new RentalRefusal(new Violation(ViolationCode::Full, ['free' => $found]), $line->equipment);
            }

            array_push($handed, ...$pieces);
        }

        if ($used !== \count($picked)) {
            throw InvalidRental::because('A piece picked belongs to none of the equipments of the rental.');
        }

        if ([] !== $refusals || [] === $handed) {
            throw new RentalRefused(new RentalDecision($refusals));
        }

        return $handed;
    }

    /**
     * @param array<array-key, int> $turning by item
     *
     * @return list<HandedPiece> fewer pieces than asked for when the stockroom is short
     */
    private function firstOnes(Equipment $equipment, int $quantity, array $turning): array
    {
        $there = $this->there($equipment);
        $quantity = max(0, min($quantity, array_sum($there) - $equipment->setAside));
        $ready = [];

        foreach ($there as $item => $available) {
            $ready[$item] = min($quantity, max(0, $available - ($turning[$item] ?? 0)));
            $quantity -= $ready[$item];
        }

        $pieces = [];

        foreach ($there as $item => $available) {
            $waiting = min($quantity, $available - $ready[$item]);
            $quantity -= $waiting;

            if ($ready[$item] + $waiting > 0) {
                $pieces[] = new HandedPiece($equipment->id, (string) $item, $ready[$item] + $waiting);
            }
        }

        return $pieces;
    }

    /**
     * The equipments whose pieces are there, but not all out of their turnaround. Those not there at all are not told
     * here: no confirmation makes them leave.
     *
     * @param list<PickedPiece> $picked
     *
     * @return list<RentalRefusal>
     *
     * @throws UnknownRental when an equipment does not exist
     */
    private function notReady(Rental $rental, array $picked, DateTimeImmutable $now): array
    {
        $refusals = [];

        foreach ($rental->lines as $line) {
            $equipment = $this->equipment($line->equipment);
            [$turning, $readyAt] = $this->turning($equipment, $now);

            if (!$readyAt instanceof DateTimeImmutable) {
                continue;
            }

            $there = $this->there($equipment);
            $chosen = $this->pickedOf($equipment, $picked);
            $ready = [] === $chosen
                ? max(0, array_sum($there) - $equipment->setAside - array_sum($turning))
                : $this->readyAmong($chosen, $there, $turning);

            if ($ready < $line->quantity && array_sum($there) - ([] === $chosen ? $equipment->setAside : 0) >= $line->quantity) {
                $refusals[] = new RentalRefusal(new Violation(ViolationCode::Full, ['free' => $ready]), $equipment->id, readyAt: $readyAt);
            }
        }

        return $refusals;
    }

    /**
     * @param non-empty-list<PickedPiece> $chosen
     * @param array<array-key, int>       $there   by item
     * @param array<array-key, int>       $turning by item
     */
    private function readyAmong(array $chosen, array $there, array $turning): int
    {
        $ready = 0;

        foreach ($this->byItem($chosen) as $item => $asked) {
            $ready += min($asked, max(0, $there[$item] - ($turning[$item] ?? 0)));
        }

        return $ready;
    }

    /**
     * The pieces of an equipment that came back in good condition and are still in their turnaround.
     *
     * @return array{array<array-key, int>, ?DateTimeImmutable} how many by item, and when the last one is ready
     */
    private function turning(Equipment $equipment, DateTimeImmutable $now): array
    {
        $seconds = $equipment->turnaroundMinutes * 60;
        $turning = [];
        $last = $now->getTimestamp();

        if (0 === $seconds) {
            return [[], null];
        }

        $recent = Interval::ofTimestamps($now->getTimestamp() - $seconds, $now->getTimestamp() + 1, $now->getTimezone());

        foreach ($this->rentals->occupying($equipment->id, $recent) as $rental) {
            foreach ($rental->returned as $piece) {
                $ready = $piece->at->getTimestamp() + $seconds;

                if ($equipment->id === $piece->equipment && PieceCondition::Good === $piece->condition && $ready > $now->getTimestamp()) {
                    $turning[$piece->item] = ($turning[$piece->item] ?? 0) + $piece->quantity;
                    $last = max($last, $ready);
                }
            }
        }

        return [$turning, [] === $turning ? null : $now->setTimestamp($last)];
    }

    /**
     * @return array<array-key, int> the pieces in the containers, by item, in the order of the equipment
     */
    private function there(Equipment $equipment): array
    {
        $there = [];

        foreach ($equipment->items as $item) {
            $there[$item] = $this->stockroom->available($item);
        }

        return $there;
    }

    /**
     * @param list<PickedPiece> $picked
     *
     * @return list<PickedPiece>
     */
    private function pickedOf(Equipment $equipment, array $picked): array
    {
        return array_values(array_filter($picked, static fn (PickedPiece $piece): bool => \in_array($piece->item, $equipment->items, true)));
    }

    /**
     * @param list<PickedPiece> $picked
     *
     * @return array<array-key, int> an identifier of digits only is an integer as a key
     */
    private function byItem(array $picked): array
    {
        $byItem = [];

        foreach ($picked as $piece) {
            $byItem[$piece->item] = ($byItem[$piece->item] ?? 0) + $piece->quantity;
        }

        return $byItem;
    }

    /**
     * @param list<PickedPiece> $chosen
     *
     * @return list<HandedPiece>
     *
     * @throws InvalidRental when they are not as many as the line
     * @throws RentalRefused when the stockroom does not hold them
     */
    private function chosen(Equipment $equipment, int $quantity, array $chosen): array
    {
        $byItem = $this->byItem($chosen);

        if (array_sum($byItem) !== $quantity) {
            throw InvalidRental::because(\sprintf('The rental takes %d pieces of "%s", not %d.', $quantity, $equipment->id, array_sum($byItem)));
        }

        foreach ($byItem as $item => $asked) {
            $available = $this->stockroom->available((string) $item);

            if ($available < $asked) {
                throw new RentalRefused(new RentalDecision([new RentalRefusal(new Violation(ViolationCode::Full, ['free' => $available]), $equipment->id)]));
            }
        }

        return array_map(static fn (PickedPiece $piece): HandedPiece => new HandedPiece($equipment->id, $piece->item, $piece->quantity, $piece->evidence), $chosen);
    }

    /**
     * The pieces counted, matched with those out.
     *
     * @param list<CountedPiece> $counted
     *
     * @return non-empty-list<ReturnedPiece>
     *
     * @throws InvalidRental when nothing is counted, or more than what is out
     */
    private function count(Rental $rental, array $counted, DateTimeImmutable $now): array
    {
        $out = [];

        foreach ($rental->outstanding() as $piece) {
            $out[$piece->item] = $piece;
        }

        $left = array_map(static fn (HandedPiece $piece): int => $piece->quantity, $out);
        $returned = [];

        foreach ($counted as $piece) {
            if (!isset($out[$piece->item]) || $left[$piece->item] < $piece->quantity) {
                throw InvalidRental::because('More pieces are counted than the rental has out.');
            }

            $left[$piece->item] -= $piece->quantity;
            $returned[] = new ReturnedPiece($out[$piece->item]->equipment, $piece->item, $piece->quantity, $piece->condition, $now, $piece->evidence);
        }

        if ([] === $returned) {
            throw InvalidRental::because('Count at least one piece.');
        }

        return $returned;
    }

    /**
     * Where the pieces go back to, by item.
     *
     * @param list<ReturnedPiece> $returned
     *
     * @return array<array-key, string>
     *
     * @throws InvalidRental when an item has no home and no container is named
     * @throws UnknownStock  when a container does not exist
     */
    private function homes(array $returned, ?string $container): array
    {
        $homes = [];

        foreach ($returned as $piece) {
            if (PieceCondition::Lost !== $piece->condition) {
                $item = $this->stockroom->item($piece->item) ?? throw UnknownRental::item();
                $home = $container ?? $item->home ?? throw InvalidRental::because(\sprintf('The item "%s" has no home: name the container it goes back to.', $item->code));
                $homes[$piece->item] = $this->stockroom->container($home)->id;

                if (PieceCondition::Damaged === $piece->condition && !$item->isUnit()) {
                    $this->equipment($piece->equipment);
                }
            }
        }

        return $homes;
    }

    /**
     * A damaged piece is not offered until it is repaired; a unit retired while it was out stays retired.
     */
    private function keepIn(ReturnedPiece $piece): void
    {
        $item = $this->stockroom->item($piece->item);

        if ($item instanceof Item && $item->isUnit()) {
            if ($item->condition->mayLeave()) {
                $this->stockroom->setCondition($piece->item, ItemCondition::NeedsRepair);
            }

            return;
        }

        $equipment = $this->equipment($piece->equipment);
        $this->equipments->save($equipment->withSetAside($equipment->setAside + $piece->quantity));
    }

    private function equipment(string $id): Equipment
    {
        return $this->equipments->get($id) ?? throw UnknownRental::equipment();
    }
}
