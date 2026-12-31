<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Memory;

use Override;
use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\Contract\Accessories;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The accessories in memory, for tests and short scripts; emptied by `reset()` between the requests of a worker.
 */
final class InMemoryAccessories implements Accessories, ResetInterface
{
    /** @var array<array-key, list<Accessory>> */
    private array $accessories = [];

    #[Override]
    public function of(string $resource): array
    {
        return $this->accessories[$resource] ?? [];
    }

    #[Override]
    public function save(string $resource, array $accessories): void
    {
        $this->accessories[$resource] = $accessories;
    }

    #[Override]
    public function reset(): void
    {
        $this->accessories = [];
    }
}
