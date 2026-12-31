<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use DateTimeImmutable;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\Reservation\Bookable;
use Phil\Reservation\Booking;
use Phil\Reservation\BookingRequest;
use Phil\Reservation\Contract\Rule;
use Phil\Reservation\Interval;
use Phil\Reservation\LoadProfile;
use Phil\Reservation\Violation;
use Phil\Reservation\ViolationCode;
use Phil\Stockroom\Contract\StockReader;
use Phil\Stockroom\Holding;
use Phil\Stockroom\Item;
use Phil\Stockroom\PlaceKind;
use Psr\Clock\ClockInterface;

/**
 * What can be rented, and when: the pieces come from the stockroom, the bookings from the rentals, and
 * `phil/reservation` compares them.
 *
 * An equipment offers the pieces of its items that are in the stockroom's containers, or out with one of its rentals
 * and so expected back, less those set aside. A piece at an event or lent to someone else is not offered, nor is an
 * item under repair or retired. This count is the one of today, whatever the dates asked for.
 */
final readonly class RentalAvailability
{
    /** The furthest `answer()` and `next()` look for another span, in days. */
    public const int MAX_SEARCH_DAYS = 180;

    /** How many times `next()` moves its start before it gives up. */
    private const int MAX_ROUNDS = 1000;

    public function __construct(
        private RentalShop $shop,
        private Equipments $equipments,
        private Rentals $rentals,
        private StockReader $stock,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Whether a selection can be rented for a span, with every reason it cannot.
     *
     * @param ?string            $replacing   the identifier of a rental left out of the count: the one being moved
     * @param bool               $rules       whether the shop's hours and rules are checked as well
     * @param ?DateTimeImmutable $requestedAt the moment the rules count from; now by default
     *
     * @throws UnknownRental when an equipment does not exist
     * @throws InvalidRental when the span is longer than a rental lasts
     */
    public function check(Selection $selection, Interval $interval, ?string $replacing = null, bool $rules = true, ?DateTimeImmutable $requestedAt = null): RentalDecision
    {
        $interval = $this->shop->interval($interval);
        $now = $this->clock->now();
        $refusals = $rules ? $this->follows($interval, $requestedAt)->refusals : [];

        foreach ($selection->lines as $line) {
            [$capacity, $bookable, $bookings] = $this->read($line->equipment, $interval, $now);

            if (0 === $capacity) {
                $refusals[] = new RentalRefusal(new Violation(ViolationCode::Quantity, ['max' => 0]), $line->equipment);

                continue;
            }

            $decision = $bookable->check(new BookingRequest($interval, $now, $line->quantity, $replacing), $bookings);
            $conflicts = array_values(array_unique($decision->conflicts));

            foreach ($decision->violations as $violation) {
                $refusals[] = new RentalRefusal($violation, $line->equipment, $conflicts);
            }
        }

        return new RentalDecision($refusals);
    }

    /**
     * Whether a span follows the shop's hours and rules, whatever the equipment.
     *
     * @param ?DateTimeImmutable $requestedAt the moment the rules count from; now by default
     *
     * @throws InvalidRental when the span is longer than a rental lasts
     */
    public function follows(Interval $interval, ?DateTimeImmutable $requestedAt = null): RentalDecision
    {
        $request = new BookingRequest($this->shop->interval($interval), $requestedAt ?? $this->clock->now());
        $refusals = [];

        foreach ($this->shop->rules as $rule) {
            $violation = $rule->check($request, $this->shop->timezone);

            if ($violation instanceof Violation) {
                $refusals[] = new RentalRefusal($violation);
            }
        }

        return new RentalDecision($refusals);
    }

    /**
     * Whether a rental that left may end later, with every reason it cannot. Its renter has the pieces already: they are
     * refused only when a rental that did not leave yet needs them over the time added, and never because the stock
     * dropped since. The shop's hours and rules are not checked.
     *
     * @param Interval $interval its new span; one that ends earlier is accepted
     *
     * @throws UnknownRental when an equipment does not exist
     */
    public function extension(Rental $rental, Interval $interval): RentalDecision
    {
        $now = $this->clock->now();
        $out = array_map(static fn (HandedPiece $piece): RentalLine => new RentalLine($piece->equipment, $piece->quantity), $rental->outstanding());
        $refusals = [];

        foreach ([] === $out ? [] : new Selection($out)->lines as $line) {
            $refusal = $this->needed($line, $rental, $interval, $now);

            if ($refusal instanceof RentalRefusal) {
                $refusals[] = $refusal;
            }
        }

        return new RentalDecision($refusals);
    }

    /**
     * The pieces of an equipment free over a whole span, its preparation and its turnaround included.
     *
     * @param bool $turnarounds whether the pieces that came back already, still in their turnaround, count as taken
     *
     * @throws UnknownRental when the equipment does not exist
     * @throws InvalidRental when the span is longer than a rental lasts
     */
    public function free(string $equipment, Interval $interval, ?string $replacing = null, bool $turnarounds = true): int
    {
        $interval = $this->shop->interval($interval);
        $now = $this->clock->now();
        [$capacity, $bookable, $bookings] = $this->read($equipment, $interval, $now);

        if (!$turnarounds) {
            $bookings = array_values(array_filter($bookings, static fn (Booking $booking): bool => $booking->interval->until > $now->getTimestamp()));
        }

        return 0 === $capacity ? 0 : $bookable->free($interval, $bookings, $replacing);
    }

    /**
     * The copies of a kit free over a whole span: as many as its scarcest part allows.
     *
     * @throws UnknownRental when one of its equipments does not exist
     * @throws InvalidRental when the span is longer than a rental lasts
     */
    public function freeKits(Kit $kit, Interval $interval): int
    {
        return min(array_map(fn (RentalLine $part): int => intdiv($this->free($part->equipment, $interval), $part->quantity), $kit->parts->lines));
    }

    /**
     * How many pieces of an equipment are free for a span, and the next span as long with the whole quantity.
     *
     * @throws UnknownRental when the equipment does not exist
     * @throws InvalidRental when the quantity, the span or the number of days is out of bounds
     */
    public function answer(string $equipment, Interval $interval, int $quantity = 1, int $searchDays = 90): QuantityAnswer
    {
        $selection = Selection::of($equipment, $quantity);

        return new QuantityAnswer($quantity, $this->free($equipment, $interval), $this->next($selection, $interval, $searchDays));
    }

    /**
     * The first span as long as the one asked for, from its start on, when the whole selection can be rented: the span
     * itself when it suits, else the first on the shop's grid of starts.
     *
     * @param int $searchDays how far to look, from the start asked for
     *
     * @throws UnknownRental when an equipment does not exist
     * @throws InvalidRental when the span or the number of days is out of bounds
     */
    public function next(Selection $selection, Interval $interval, int $searchDays = 90): ?Interval
    {
        if ($searchDays < 1 || $searchDays > self::MAX_SEARCH_DAYS) {
            throw InvalidRental::because(\sprintf('Another span is looked for over 1 to %d days.', self::MAX_SEARCH_DAYS));
        }

        $interval = $this->shop->interval($interval);

        if ($this->check($selection, $interval)->allowed()) {
            return $interval;
        }

        $now = $this->clock->now();
        $minutes = intdiv($interval->seconds() + 59, 60);
        $from = max($interval->from, $now->getTimestamp());
        $until = $from + $searchDays * 86_400 + $minutes * 60;
        $period = Interval::ofTimestamps($from, $until, $this->shop->timezone);
        $read = [];

        foreach ($selection->lines as $line) {
            [$capacity, $bookable, $bookings] = $this->read($line->equipment, $period, $now, $this->shop->rules);

            if ($capacity < $line->quantity) {
                return null;
            }

            $read[] = [$bookable, $bookings, $line->quantity];
        }

        // Each equipment gives its first free start from the current one; the latest of them is the next candidate,
        // until all give the same.
        for ($round = 0; $round < self::MAX_ROUNDS; ++$round) {
            $starts = [];

            foreach ($read as [$bookable, $bookings, $quantity]) {
                $slot = $bookable->slots(Interval::ofTimestamps($from, $until, $this->shop->timezone), $minutes, $bookings, $now, $quantity, $this->shop->step, 1)[0] ?? null;

                if (!$slot instanceof Interval) {
                    return null;
                }

                $starts[$slot->from] = $slot;
                $from = $slot->from;
            }

            if (1 === \count($starts)) {
                return $starts[$from];
            }
        }

        return null;
    }

    /**
     * Why the pieces of an equipment are not free in a period: the preparation, the rental itself and the turnaround
     * apart, so that the time billed is told from the time needed to put the equipment back in shape.
     *
     * @return list<Occupation> by start
     *
     * @throws UnknownRental when the equipment does not exist
     * @throws InvalidRental when the period is longer than a rental lasts
     */
    public function occupations(string $equipment, Interval $period): array
    {
        $period = $this->shop->interval($period);
        [, $bookable, $bookings] = $this->read($equipment, $period, $this->clock->now());
        $occupations = [];

        foreach ($bookings as $booking) {
            foreach ($this->parts($bookable, $booking) as [$kind, $from, $until]) {
                if ($from < $until && $from < $period->until && $period->from < $until) {
                    $occupations[] = new Occupation($booking->id, $kind, Interval::ofTimestamps($from, $until, $this->shop->timezone), $booking->quantity);
                }
            }
        }

        usort($occupations, static fn (Occupation $a, Occupation $b): int => [$a->interval->from, $a->interval->until, $a->rental] <=> [$b->interval->from, $b->interval->until, $b->rental]);

        return $occupations;
    }

    /**
     * An equipment day by day on the shop's calendar, every day the period touches.
     *
     * @return list<EquipmentDay>
     *
     * @throws UnknownRental when the equipment does not exist
     * @throws InvalidRental when the period is longer than a rental lasts
     */
    public function days(string $equipment, Interval $period): array
    {
        $dates = $this->shop->calendarDays($period);
        $midnight = static fn (string $date, RentalShop $shop): int => new DateTimeImmutable($date, $shop->timezone)->getTimestamp();
        $last = new DateTimeImmutable($dates[\count($dates) - 1])->modify('+1 day')->format('Y-m-d');
        $whole = Interval::ofTimestamps($midnight($dates[0], $this->shop), $midnight($last, $this->shop), $this->shop->timezone);
        [$capacity, $bookable, $bookings] = $this->read($equipment, $whole, $this->clock->now());
        $rented = [];
        $turnaround = [];

        foreach ($bookings as $booking) {
            foreach ($this->parts($bookable, $booking) as [$kind, $from, $until]) {
                if (OccupationKind::Rented === $kind) {
                    $rented[] = [$from, $until, $booking->quantity];
                } else {
                    $turnaround[] = [$from, $until, $booking->quantity];
                }
            }
        }

        $loads = [LoadProfile::of($rented), LoadProfile::of($turnaround), LoadProfile::of([...$rented, ...$turnaround])];
        $days = [];

        foreach ($dates as $index => $date) {
            $from = $midnight($date, $this->shop);
            $until = $midnight($dates[$index + 1] ?? $last, $this->shop);
            $held = $loads[2]->peak($from, $until);
            $days[] = new EquipmentDay($date, $loads[0]->peak($from, $until), $loads[1]->peak($from, $until), max(0, $capacity - $held), max(0, $held - $capacity));
        }

        return $days;
    }

    /**
     * Why the pieces of a line cannot stay out longer: the other rentals do not have enough without them. The time added
     * starts where the turnaround of the rental ended, or now when that is past.
     *
     * @throws UnknownRental when the equipment does not exist
     */
    private function needed(RentalLine $line, Rental $rental, Interval $interval, DateTimeImmutable $now): ?RentalRefusal
    {
        $equipment = $this->equipments->get($line->equipment) ?? throw UnknownRental::equipment();
        $before = $equipment->preparationMinutes * 60;
        $after = $equipment->turnaroundMinutes * 60;
        $from = max($rental->interval->until + $after, $now->getTimestamp());
        $until = $interval->until + $after;

        if ($until <= $from) {
            return null;
        }

        $added = Interval::ofTimestamps($from, $until, $this->shop->timezone);
        $buffers = $equipment->preparationMinutes + $equipment->turnaroundMinutes;
        $out = [];
        $spans = [];
        $conflicts = [];
        $waiting = false;

        foreach ($this->rentals->occupying($equipment->id, $added->widen($buffers, $buffers)) as $other) {
            if ($other->id === $rental->id) {
                continue;
            }

            if (RentalStatus::Out === $other->status) {
                $out[$other->id] = true;
            }

            foreach ($other->bookings($equipment->id, $now) as $booking) {
                $span = [$booking->interval->from - $before, $booking->interval->until + $after, $booking->quantity];

                if ($span[0] < $until && $from < $span[1]) {
                    $spans[] = $span;
                    $conflicts[] = $other->id;
                    $waiting = $waiting || !$other->handedOverAt instanceof DateTimeImmutable;
                }
            }
        }

        // Without the pieces of this rental: those in the containers, and those the other rentals will bring back.
        $spare = $this->capacity($equipment, $out) - LoadProfile::of($spans)->peak($from, $until);

        return $waiting && $spare < 0
            ? new RentalRefusal(new Violation(ViolationCode::Full, ['free' => max(0, $line->quantity + $spare)]), $line->equipment, array_values(array_unique($conflicts)))
            : null;
    }

    /**
     * @return list<array{OccupationKind, int, int}>
     */
    private function parts(Bookable $bookable, Booking $booking): array
    {
        $from = $booking->interval->from;
        $until = $booking->interval->until;

        return [
            [OccupationKind::Preparation, $from - $bookable->bufferBefore * 60, $from],
            [OccupationKind::Rented, $from, $until],
            [OccupationKind::Turnaround, $until, $until + $bookable->bufferAfter * 60],
        ];
    }

    /**
     * The pieces an equipment offers, how `phil/reservation` books them, and the bookings that may meet a span.
     *
     * @param list<Rule> $rules
     *
     * @return array{int, Bookable, list<Booking>} the pieces offered, none included; a bookable has one at least
     *
     * @throws UnknownRental when the equipment does not exist
     */
    private function read(string $id, Interval $span, DateTimeImmutable $now, array $rules = []): array
    {
        $equipment = $this->equipments->get($id) ?? throw UnknownRental::equipment();
        $buffers = $equipment->preparationMinutes + $equipment->turnaroundMinutes;
        $rentals = $this->rentals->occupying($id, $span->widen($buffers, $buffers));
        $out = [];
        $bookings = [];

        foreach ($rentals as $rental) {
            if (RentalStatus::Out === $rental->status) {
                $out[$rental->id] = true;
            }

            foreach ($rental->bookings($id, $now) as $booking) {
                $bookings[] = $booking;
            }
        }

        $capacity = $this->capacity($equipment, $out);

        return [$capacity, new Bookable(max(1, $capacity), $equipment->preparationMinutes, $equipment->turnaroundMinutes, rules: $rules, timezone: $this->shop->timezone), $bookings];
    }

    /**
     * @param array<array-key, true> $out the identifiers of the rentals out
     */
    private function capacity(Equipment $equipment, array $out): int
    {
        $pieces = 0;

        foreach ($equipment->items as $id) {
            $item = $this->stock->item($id);

            if (!$item instanceof Item || !$item->condition->mayLeave()) {
                continue;
            }

            foreach ($this->stock->holdings($id) as $holding) {
                $pieces += $this->isOffered($holding, $out) ? $holding->quantity : 0;
            }
        }

        return max(0, $pieces - $equipment->setAside);
    }

    /**
     * @param array<array-key, true> $out
     */
    private function isOffered(Holding $holding, array $out): bool
    {
        return $holding->place->isContainer() || (PlaceKind::Holder === $holding->place->kind && isset($out[$holding->place->reference]));
    }
}
