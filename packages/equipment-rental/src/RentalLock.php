<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Closure;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\UnknownRental;

/**
 * Changes rentals under the lock of their equipments: read once to know what to lock, then again once it is locked.
 *
 * @internal
 */
final readonly class RentalLock
{
    public function __construct(
        private Rentals $rentals,
    ) {
    }

    /**
     * @throws UnknownRental when it does not exist
     */
    public function rental(string $id): Rental
    {
        return $this->rentals->get($id) ?? throw UnknownRental::rental();
    }

    /**
     * @param Closure(Rental): Rental $work
     * @param list<string>            $equipments locked as well as the rental's own
     *
     * @throws UnknownRental when it does not exist
     * @throws InvalidRental when its equipments changed in the meantime
     */
    public function change(string $id, Closure $work, array $equipments = []): Rental
    {
        $rental = $this->rental($id);

        return $this->changeAll([$rental], $work, $equipments)[0] ?? $rental;
    }

    /**
     * Several rentals in one transaction: all of them change, or none does.
     *
     * @param list<Rental>            $rentals
     * @param Closure(Rental): Rental $work
     * @param list<string>            $equipments
     *
     * @return list<Rental>
     *
     * @throws UnknownRental when one does not exist any more
     * @throws InvalidRental when the equipments of one changed in the meantime
     */
    public function changeAll(array $rentals, Closure $work, array $equipments = []): array
    {
        $locked = array_values(array_unique([...$equipments, ...array_merge(...array_map(static fn (Rental $rental): array => $rental->selection()->equipments(), $rentals))]));
        sort($locked, \SORT_STRING);

        if ([] === $rentals || [] === $locked) {
            return [];
        }

        return $this->rentals->exclusively($locked, fn (): array => array_map(function (Rental $known) use ($locked, $work): Rental {
            $rental = $this->rental($known->id);

            if ([] !== array_diff($rental->selection()->equipments(), $locked)) {
                throw InvalidRental::because('The rental changed in the meantime: try again.');
            }

            $changed = $work($rental);

            if ($changed !== $rental) {
                $this->rentals->save($changed);
            }

            return $changed;
        }, $rentals));
    }
}
