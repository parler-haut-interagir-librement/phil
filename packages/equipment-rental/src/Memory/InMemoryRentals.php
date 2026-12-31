<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Memory;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\Reservation\Interval;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The rentals in memory, for tests and short scripts; emptied by `reset()` between the requests of a worker. One
 * process alone reads them: `exclusively()` locks nothing, and undoes nothing when the work throws.
 */
final class InMemoryRentals implements Rentals, ResetInterface
{
    /** @var array<array-key, Rental> */
    private array $rentals = [];

    #[Override]
    public function get(string $id): ?Rental
    {
        return $this->rentals[$id] ?? null;
    }

    #[Override]
    public function save(Rental $rental): void
    {
        $this->rentals[$rental->id] = $rental;
    }

    #[Override]
    public function remove(string $id): void
    {
        unset($this->rentals[$id]);
    }

    #[Override]
    public function occupying(string $equipment, Interval $span): array
    {
        return $this->where(static fn (Rental $rental): bool => array_any($rental->lines, static fn (RentedLine $line): bool => $equipment === $line->equipment)
            && (RentalStatus::Out === $rental->status || (self::counts($rental) && self::meets($rental, $span))));
    }

    #[Override]
    public function ofReference(string $reference): array
    {
        return $this->sorted(static fn (Rental $rental): bool => $reference === $rental->reference, static fn (Rental $rental): int => $rental->createdAt->getTimestamp());
    }

    #[Override]
    public function starting(Interval $span, int $limit): array
    {
        return \array_slice($this->sorted(
            static fn (Rental $rental): bool => RentalStatus::Confirmed === $rental->status && $span->from <= $rental->interval->from && $rental->interval->from < $span->until,
            static fn (Rental $rental): int => $rental->interval->from,
        ), 0, max(0, $limit));
    }

    #[Override]
    public function overdue(DateTimeImmutable $now, int $limit): array
    {
        return \array_slice($this->sorted(static fn (Rental $rental): bool => $rental->isOverdue($now), static fn (Rental $rental): int => $rental->interval->until), 0, max(0, $limit));
    }

    #[Override]
    public function expiredHolds(DateTimeImmutable $now, int $limit): array
    {
        return \array_slice($this->sorted(
            static fn (Rental $rental): bool => RentalStatus::Held === $rental->status && !$rental->isLive($now),
            static fn (Rental $rental): int => $rental->holdExpiresAt?->getTimestamp() ?? 0,
        ), 0, max(0, $limit));
    }

    #[Override]
    public function settledBefore(DateTimeImmutable $before, int $limit): array
    {
        return \array_slice($this->sorted(
            static fn (Rental $rental): bool => $rental->isSettled() && $rental->closedAt < $before,
            static fn (Rental $rental): int => $rental->closedAt?->getTimestamp() ?? 0,
        ), 0, max(0, $limit));
    }

    #[Override]
    public function exclusively(array $equipments, Closure $work): mixed
    {
        return $work();
    }

    #[Override]
    public function reset(): void
    {
        $this->rentals = [];
    }

    private static function counts(Rental $rental): bool
    {
        return \in_array($rental->status, [RentalStatus::Held, RentalStatus::Confirmed, RentalStatus::Returned], true);
    }

    private static function meets(Rental $rental, Interval $span): bool
    {
        $from = min($rental->interval->from, $rental->handedOverAt?->getTimestamp() ?? $rental->interval->from);
        $until = max($rental->interval->until, $rental->closedAt?->getTimestamp() ?? $rental->interval->until);

        return $from < $span->until && $span->from < $until;
    }

    /**
     * @param Closure(Rental): bool $kept
     *
     * @return list<Rental>
     */
    private function where(Closure $kept): array
    {
        return array_values(array_filter($this->rentals, $kept));
    }

    /**
     * @param Closure(Rental): bool $kept
     * @param Closure(Rental): int  $moment
     *
     * @return list<Rental>
     */
    private function sorted(Closure $kept, Closure $moment): array
    {
        $rentals = $this->where($kept);
        usort($rentals, static fn (Rental $a, Rental $b): int => [$moment($a), $a->id] <=> [$moment($b), $b->id]);

        return $rentals;
    }
}
