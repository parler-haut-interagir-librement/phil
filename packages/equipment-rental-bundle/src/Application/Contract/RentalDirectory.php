<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Application\Contract;

use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;

/**
 * The lists the pages and the privacy requests read, which the ports of `phil/equipment-rental` do not give.
 */
interface RentalDirectory
{
    /**
     * @return list<Rental> the latest start first
     */
    public function ofHolder(string $holder, int $limit, int $offset = 0): array;

    /**
     * @return list<Rental> the latest start first
     */
    public function withStatus(RentalStatus $status, int $limit, int $offset = 0): array;

    /**
     * The rentals closed whose deposit or fees are not settled yet.
     *
     * @return list<Rental> the oldest first
     */
    public function toSettle(int $limit): array;

    /**
     * @return list<Equipment> by name
     */
    public function equipments(int $limit, int $offset = 0): array;

    /**
     * @return list<Kit> by name
     */
    public function kits(int $limit, int $offset = 0): array;

    /**
     * The names of some equipments, all read at once.
     *
     * @param list<string> $equipments
     *
     * @return array<array-key, string> by identifier; an equipment that does not exist is left out
     */
    public function names(array $equipments): array;
}
