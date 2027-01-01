<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Contract;

use Phil\EquipmentRental\Equipment;

/**
 * Where the equipments are kept.
 */
interface Equipments
{
    public function get(string $id): ?Equipment;

    /**
     * The equipment an item of the stockroom belongs to: one at most, so that no piece is offered twice.
     */
    public function ofItem(string $item): ?Equipment;

    /**
     * Adds the equipment, or replaces the one of its identifier.
     */
    public function save(Equipment $equipment): void;
}
