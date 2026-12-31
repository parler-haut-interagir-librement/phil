<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Memory;

use Override;
use Phil\EquipmentRental\Contract\Kits;
use Phil\EquipmentRental\Kit;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The kits in memory, for tests and short scripts; emptied by `reset()` between the requests of a worker.
 */
final class InMemoryKits implements Kits, ResetInterface
{
    /** @var array<array-key, Kit> */
    private array $kits = [];

    #[Override]
    public function get(string $id): ?Kit
    {
        return $this->kits[$id] ?? null;
    }

    #[Override]
    public function save(Kit $kit): void
    {
        $this->kits[$kit->id] = $kit;
    }

    #[Override]
    public function reset(): void
    {
        $this->kits = [];
    }
}
