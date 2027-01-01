<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Contract;

use Closure;
use DateTimeImmutable;
use Phil\EquipmentRental\Rental;
use Phil\Reservation\Interval;

/**
 * Where the rentals are kept, and the lock that makes the requests on one equipment run one at a time.
 */
interface Rentals
{
    public function get(string $id): ?Rental;

    /**
     * Adds the rental, or replaces the one of its identifier.
     */
    public function save(Rental $rental): void;

    public function remove(string $id): void;

    /**
     * The rentals of an equipment to count for a span. Every rental out is among them, whatever its dates, since its
     * pieces are missing from the containers; so are those held, confirmed or returned whose time — from the earlier of
     * their start and their handover to the later of their end and their last return — meets the span. A rental given in
     * excess changes nothing; one left out rents the same piece twice.
     *
     * @return list<Rental>
     */
    public function occupying(string $equipment, Interval $span): array;

    /**
     * The rentals that go with a reservation or an order, the oldest first.
     *
     * @return list<Rental>
     */
    public function ofReference(string $reference): array;

    /**
     * The rentals confirmed and not collected yet that start in a span, at most `$limit`: what to prepare.
     *
     * @return list<Rental> by start
     */
    public function starting(Interval $span, int $limit): array;

    /**
     * The rentals out whose end is past, at most `$limit`.
     *
     * @return list<Rental> the longest overdue first
     */
    public function overdue(DateTimeImmutable $now, int $limit): array;

    /**
     * The holds whose moment has come, at most `$limit`.
     *
     * @return list<Rental> the oldest first
     */
    public function expiredHolds(DateTimeImmutable $now, int $limit): array;

    /**
     * The rentals closed before a moment and settled — `Rental::isSettled()` —, at most `$limit`.
     *
     * @return list<Rental> the oldest first
     */
    public function settledBefore(DateTimeImmutable $before, int $limit): array;

    /**
     * Runs the work in a transaction that holds a lock on each equipment, taken in the order given, so that two
     * requests cannot both take the last piece. The stores of the stockroom write in the same transaction. When the
     * work throws, nothing it wrote is kept.
     *
     * @template T
     *
     * @param non-empty-list<string> $equipments sorted
     * @param Closure(): T           $work
     *
     * @return T
     */
    public function exclusively(array $equipments, Closure $work): mixed;
}
