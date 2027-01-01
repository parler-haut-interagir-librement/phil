<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use DateTimeImmutable;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\Money\Money;
use Phil\Reservation\Booking;
use Phil\Reservation\Interval;

/**
 * Equipments rented for a span: held, confirmed, out with their renter, then returned — or cancelled, or expired. It
 * says which pieces left, which came back and in which condition, and it gives `phil/reservation` the bookings its
 * pieces make: an early return frees them early, a late one keeps them as long as it lasts.
 *
 * Its holder is an identifier the application gives — an account, an order —, never a name or an e-mail address. A
 * rental does not change: each method gives another one, which the store saves in place of the first.
 */
final readonly class Rental
{
    /**
     * Every value is public, so that a store writes them down and builds the rental again; to make a new one, call
     * `RentalDesk`.
     *
     * @param list<RentedLine>    $lines
     * @param ?string             $reference        what it goes with: the reservation of a room, an order
     * @param ?string             $depositReference what the payment provider calls the deposit held; `null` when none is
     * @param list<HandedPiece>   $handed
     * @param list<ReturnedPiece> $returned
     * @param ?DateTimeImmutable  $closedAt         when it was returned whole, cancelled or expired
     *
     * @throws InvalidRental when an identifier is not one, there is no line, or the terms mix two currencies
     */
    public function __construct(
        public string $id,
        public string $holder,
        public Interval $interval,
        public array $lines,
        public RentalStatus $status,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $holdExpiresAt = null,
        public ?string $reference = null,
        public ?string $depositReference = null,
        public ?DateTimeImmutable $handedOverAt = null,
        public array $handed = [],
        public array $returned = [],
        public ?DateTimeImmutable $closedAt = null,
        public ?Settlement $settlement = null,
    ) {
        Field::identifier($id, 'identifier of a rental');
        Field::identifier($holder, 'holder of a rental');

        if (null !== $reference) {
            Field::identifier($reference, 'reference of a rental');
        }

        if ([] === $lines) {
            throw InvalidRental::because('A rental has at least one equipment.');
        }

        $this->assertOneCurrency($lines);
    }

    /**
     * What was chosen, without its terms.
     */
    public function selection(): Selection
    {
        return new Selection(array_map(static fn (RentedLine $line): RentalLine => new RentalLine($line->equipment, $line->quantity), $this->lines));
    }

    /**
     * Whether it keeps its pieces from others: confirmed, held and not expired, or out.
     */
    public function isLive(DateTimeImmutable $now): bool
    {
        return RentalStatus::Confirmed === $this->status
            || RentalStatus::Out === $this->status
            || (RentalStatus::Held === $this->status && $this->holdExpiresAt instanceof DateTimeImmutable && $now->getTimestamp() < $this->holdExpiresAt->getTimestamp());
    }

    /**
     * Whether pieces are still out after its end.
     */
    public function isOverdue(DateTimeImmutable $now): bool
    {
        return RentalStatus::Out === $this->status && $this->interval->until < $now->getTimestamp();
    }

    /**
     * The pieces still out, one entry per equipment and item.
     *
     * @return list<HandedPiece> without the evidence of their departure, which `$handed` keeps
     */
    public function outstanding(): array
    {
        $left = [];

        foreach ($this->handed as $piece) {
            $left[$piece->equipment."\n".$piece->item] = [$piece, ($left[$piece->equipment."\n".$piece->item][1] ?? 0) + $piece->quantity];
        }

        foreach ($this->returned as $piece) {
            $key = $piece->equipment."\n".$piece->item;

            if (isset($left[$key])) {
                $left[$key][1] -= $piece->quantity;
            }
        }

        $outstanding = [];

        foreach ($left as [$piece, $quantity]) {
            if ($quantity > 0) {
                $outstanding[] = new HandedPiece($piece->equipment, $piece->item, $quantity);
            }
        }

        return $outstanding;
    }

    /**
     * The bookings its pieces of an equipment make, all under its identifier: its span before it leaves; then a booking
     * to the moment they came back for the pieces returned in good condition, and one to its end — or to now when it is
     * late — for those still out. A piece damaged or lost makes none: it is no longer among those offered.
     *
     * @return list<Booking>
     */
    public function bookings(string $equipment, DateTimeImmutable $now): array
    {
        if (!$this->handedOverAt instanceof DateTimeImmutable) {
            return $this->isLive($now)
                ? array_values(array_map(
                    fn (RentedLine $line): Booking => new Booking($this->id, $this->interval, $line->quantity),
                    array_filter($this->lines, static fn (RentedLine $line): bool => $equipment === $line->equipment),
                ))
                : [];
        }

        $from = min($this->interval->from, $this->handedOverAt->getTimestamp());
        $bookings = [];

        foreach ($this->returned as $piece) {
            if ($equipment === $piece->equipment && PieceCondition::Good === $piece->condition) {
                $bookings[] = $this->booking($from, $piece->at->getTimestamp(), $piece->quantity);
            }
        }

        foreach ($this->outstanding() as $piece) {
            if ($equipment === $piece->equipment) {
                $bookings[] = $this->booking($from, max($this->interval->until, $now->getTimestamp() + 1), $piece->quantity);
            }
        }

        return $bookings;
    }

    /**
     * The deposit its lines ask for, or `null` when they ask for none.
     */
    public function deposit(): ?Money
    {
        $total = null;

        foreach ($this->lines as $line) {
            if ($line->deposit instanceof Money) {
                $amount = $line->deposit->multiply($line->quantity);
                $total = $total instanceof Money ? $total->add($amount) : $amount;
            }
        }

        return $total;
    }

    /**
     * What the pieces that came back late cost, and those still out as if they came back now; `null` when none of its
     * lines has a late fee. A piece lost is late until it is written off.
     */
    public function lateFee(DateTimeImmutable $now): ?Money
    {
        $total = null;

        foreach ($this->lines as $line) {
            if (!$line->lateFee instanceof LateFee) {
                continue;
            }

            $total ??= Money::zero($line->lateFee->amount->currency);

            foreach ($this->returned as $piece) {
                if ($line->equipment === $piece->equipment) {
                    $total = $total->add($line->lateFee->due($this->interval->end, $piece->at, $piece->quantity));
                }
            }

            foreach ($this->outstanding() as $piece) {
                if ($line->equipment === $piece->equipment) {
                    $total = $total->add($line->lateFee->due($this->interval->end, $now, $piece->quantity));
                }
            }
        }

        return $total;
    }

    /**
     * Whether nothing is left to do with it: closed, no deposit still held, no late fee left unsettled.
     */
    public function isSettled(): bool
    {
        if (!$this->status->isClosed() || !$this->closedAt instanceof DateTimeImmutable) {
            return false;
        }

        if ($this->settlement instanceof Settlement) {
            return $this->settlement->collected;
        }

        return null === $this->depositReference && true !== $this->lateFee($this->closedAt)?->isPositive();
    }

    /**
     * @throws InvalidRental when it is neither held nor expired
     */
    public function confirm(): self
    {
        if (RentalStatus::Held !== $this->status && RentalStatus::Expired !== $this->status) {
            throw $this->refuses('confirmed');
        }

        return clone($this, ['status' => RentalStatus::Confirmed, 'holdExpiresAt' => null, 'closedAt' => null]);
    }

    /**
     * @throws InvalidRental when it left already or is closed
     */
    public function cancel(DateTimeImmutable $now): self
    {
        $this->assertNotLeft('cancelled');

        return clone($this, ['status' => RentalStatus::Cancelled, 'holdExpiresAt' => null, 'closedAt' => $now]);
    }

    /**
     * @throws InvalidRental when it is not a hold
     */
    public function expire(DateTimeImmutable $now): self
    {
        if (RentalStatus::Held !== $this->status) {
            throw $this->refuses('expired');
        }

        return clone($this, ['status' => RentalStatus::Expired, 'holdExpiresAt' => null, 'closedAt' => $now]);
    }

    /**
     * Another span, and other lines when they are given. A hold that expired moves as well, and stays expired.
     *
     * @param ?list<RentedLine> $lines
     *
     * @throws InvalidRental when it is returned or cancelled; or when it is out, and its start or its lines change
     */
    public function reschedule(Interval $interval, ?array $lines = null): self
    {
        if (RentalStatus::Returned === $this->status || RentalStatus::Cancelled === $this->status) {
            throw $this->refuses('moved');
        }

        if (RentalStatus::Out === $this->status && (null !== $lines || $interval->from !== $this->interval->from)) {
            throw InvalidRental::because('Only the end of a rental that left changes.');
        }

        if ([] === $lines) {
            throw InvalidRental::because('A rental has at least one equipment.');
        }

        if (null !== $lines && null !== $this->depositReference) {
            throw InvalidRental::because('A deposit is held for these equipments: release it before changing them.');
        }

        $this->assertOneCurrency($lines ?? []);

        return clone($this, ['interval' => $interval, 'lines' => $lines ?? $this->lines]);
    }

    /**
     * @throws InvalidRental when it left already or is closed
     */
    public function withDeposit(string $reference): self
    {
        $this->assertNotLeft('given a deposit');

        if ('' === $reference || \strlen($reference) > 255) {
            throw InvalidRental::because('The reference of a deposit has from 1 to 255 bytes.');
        }

        return clone($this, ['depositReference' => $reference]);
    }

    public function withoutDeposit(): self
    {
        return clone($this, ['depositReference' => null]);
    }

    /**
     * Its pieces left.
     *
     * @param non-empty-list<HandedPiece> $pieces
     *
     * @throws InvalidRental when it is not confirmed
     */
    public function handOver(array $pieces, DateTimeImmutable $now): self
    {
        if (RentalStatus::Confirmed !== $this->status) {
            throw $this->refuses('handed over');
        }

        return clone($this, ['status' => RentalStatus::Out, 'handed' => $pieces, 'handedOverAt' => $now]);
    }

    /**
     * Pieces came back or were written off; it is returned once none is left.
     *
     * @param non-empty-list<ReturnedPiece> $pieces
     *
     * @throws InvalidRental when it is not out
     */
    public function takeBack(array $pieces, DateTimeImmutable $now): self
    {
        if (RentalStatus::Out !== $this->status) {
            throw $this->refuses('taken back');
        }

        $rental = clone($this, ['returned' => [...$this->returned, ...$pieces]]);

        return [] === $rental->outstanding() ? clone($rental, ['status' => RentalStatus::Returned, 'closedAt' => $now]) : $rental;
    }

    /**
     * @throws InvalidRental when it is not returned
     */
    public function settle(Settlement $settlement): self
    {
        if (RentalStatus::Returned !== $this->status) {
            throw $this->refuses('settled');
        }

        return clone($this, ['settlement' => $settlement]);
    }

    /**
     * @param list<RentedLine> $lines
     *
     * @throws InvalidRental when the deposits and the late fees are not all in one currency
     */
    private function assertOneCurrency(array $lines): void
    {
        $codes = [];

        foreach ($lines as $line) {
            foreach ([$line->deposit, $line->lateFee?->amount] as $amount) {
                if ($amount instanceof Money) {
                    $codes[] = $amount->currency->code;
                }
            }
        }

        if (\count(array_unique($codes)) > 1) {
            throw InvalidRental::because('The deposits and the late fees of a rental are in one currency.');
        }
    }

    private function booking(int $from, int $until, int $quantity): Booking
    {
        return new Booking($this->id, Interval::ofTimestamps($from, max($until, $from + 1), $this->interval->start->getTimezone()), $quantity);
    }

    private function assertNotLeft(string $change): void
    {
        if (RentalStatus::Held !== $this->status && RentalStatus::Confirmed !== $this->status) {
            throw $this->refuses($change);
        }
    }

    private function refuses(string $change): InvalidRental
    {
        return InvalidRental::because(\sprintf('A rental %s is not %s.', $this->status->value, $change));
    }
}
