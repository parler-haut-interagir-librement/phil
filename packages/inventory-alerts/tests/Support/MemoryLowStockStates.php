<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\Tests\Support;

use Closure;
use Phil\InventoryAlerts\Contract\LowStockStateStore;
use Phil\InventoryAlerts\LowStock\LowStockSituation;

/**
 * The situations told to the staff, kept in memory, with the number of changes.
 */
final class MemoryLowStockStates implements LowStockStateStore
{
    public int $changes = 0;

    /** @var ?Closure(): mixed what another request does just before the next change */
    public ?Closure $beforeChange = null;

    /** @var array<string, ?LowStockSituation> */
    public array $situations = [];

    public function situation(string $sku, string $location): ?LowStockSituation
    {
        return $this->situations[$sku."\0".$location] ?? null;
    }

    public function change(string $sku, string $location, ?LowStockSituation $from, ?LowStockSituation $to): bool
    {
        $beforeChange = $this->beforeChange;
        $this->beforeChange = null;

        if ($beforeChange instanceof Closure) {
            $beforeChange();
        }

        if ($this->situation($sku, $location) !== $from) {
            return false;
        }

        ++$this->changes;
        $this->situations[$sku."\0".$location] = $to;

        return true;
    }
}
