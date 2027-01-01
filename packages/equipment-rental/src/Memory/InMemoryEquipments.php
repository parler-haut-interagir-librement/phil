<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Memory;

use Override;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Equipment;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The equipments in memory, for tests and short scripts; emptied by `reset()` between the requests of a worker.
 */
final class InMemoryEquipments implements Equipments, ResetInterface
{
    /** @var array<array-key, Equipment> */
    private array $equipments = [];

    #[Override]
    public function get(string $id): ?Equipment
    {
        return $this->equipments[$id] ?? null;
    }

    #[Override]
    public function ofItem(string $item): ?Equipment
    {
        return array_find($this->equipments, static fn (Equipment $equipment): bool => \in_array($item, $equipment->items, true));
    }

    #[Override]
    public function save(Equipment $equipment): void
    {
        $this->equipments[$equipment->id] = $equipment;
    }

    #[Override]
    public function reset(): void
    {
        $this->equipments = [];
    }
}
