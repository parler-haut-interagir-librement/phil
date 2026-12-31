<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Contract;

use Phil\EquipmentRental\Kit;

/**
 * Where the kits are kept.
 */
interface Kits
{
    public function get(string $id): ?Kit;

    /**
     * Adds the kit, or replaces the one of its identifier.
     */
    public function save(Kit $kit): void;
}
