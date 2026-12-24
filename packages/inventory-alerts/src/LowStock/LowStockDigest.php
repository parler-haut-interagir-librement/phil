<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\LowStock;

/**
 * The low-stock alerts of one location, sent together to its staff.
 */
final readonly class LowStockDigest
{
    /**
     * @param non-empty-list<LowStockAlert> $alerts in the order of the movements
     */
    public function __construct(
        public string $location,
        public array $alerts,
    ) {
    }

    /**
     * The identifiers of the movements that raised the alerts, for a message put on a queue.
     *
     * @return non-empty-list<string>
     */
    public function movementIds(): array
    {
        return array_map(static fn (LowStockAlert $alert): string => $alert->movement->id, $this->alerts);
    }

    /**
     * The same key for the same alerts at the same location, 64 hexadecimal characters: what a queue drops a duplicate
     * by.
     */
    public function key(): string
    {
        // No code has a control character: the separators cannot be confused with one.
        return hash('sha256', implode("\n", [
            $this->location,
            ...array_map(static fn (LowStockAlert $alert): string => $alert->sku."\0".$alert->situation->value."\0".$alert->movement->id, $this->alerts),
        ]));
    }
}
