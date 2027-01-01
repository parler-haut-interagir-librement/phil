<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Memory\InMemoryRentals;
use Phil\EquipmentRental\Rental;
use Phil\Reservation\Interval;

/**
 * The rentals in memory, with the locks taken written down, and what another request does just before one is.
 */
final class WatchedRentals implements Rentals
{
    /** @var list<list<string>> the equipments of each lock */
    public array $locks = [];

    /** @var ?Closure(): mixed what another request does just before the next lock, once */
    public ?Closure $before = null;

    public function __construct(
        private readonly InMemoryRentals $rentals = new InMemoryRentals(),
    ) {
    }

    #[Override]
    public function get(string $id): ?Rental
    {
        return $this->rentals->get($id);
    }

    #[Override]
    public function save(Rental $rental): void
    {
        $this->rentals->save($rental);
    }

    #[Override]
    public function remove(string $id): void
    {
        $this->rentals->remove($id);
    }

    #[Override]
    public function occupying(string $equipment, Interval $span): array
    {
        return $this->rentals->occupying($equipment, $span);
    }

    #[Override]
    public function ofReference(string $reference): array
    {
        return $this->rentals->ofReference($reference);
    }

    #[Override]
    public function starting(Interval $span, int $limit): array
    {
        return $this->rentals->starting($span, $limit);
    }

    #[Override]
    public function overdue(DateTimeImmutable $now, int $limit): array
    {
        return $this->rentals->overdue($now, $limit);
    }

    #[Override]
    public function expiredHolds(DateTimeImmutable $now, int $limit): array
    {
        return $this->rentals->expiredHolds($now, $limit);
    }

    #[Override]
    public function settledBefore(DateTimeImmutable $before, int $limit): array
    {
        return $this->rentals->settledBefore($before, $limit);
    }

    #[Override]
    public function exclusively(array $equipments, Closure $work): mixed
    {
        $before = $this->before;
        $this->before = null;

        if ($before instanceof Closure) {
            $before();
        }

        $this->locks[] = $equipments;

        return $this->rentals->exclusively($equipments, $work);
    }
}
