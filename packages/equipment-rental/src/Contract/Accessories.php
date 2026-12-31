<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Contract;

use Phil\EquipmentRental\Accessory;

/**
 * Where the accessories of each resource booked elsewhere are kept.
 */
interface Accessories
{
    /**
     * @return list<Accessory> none when the resource has none
     */
    public function of(string $resource): array;

    /**
     * Replaces the accessories of a resource; an empty list removes them.
     *
     * @param list<Accessory> $accessories
     */
    public function save(string $resource, array $accessories): void;
}
