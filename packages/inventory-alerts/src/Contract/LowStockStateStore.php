<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\Contract;

use Phil\InventoryAlerts\LowStock\LowStockSituation;

/**
 * The situation last told to the staff for each SKU at each location, so an alert is sent again only when the
 * situation changes. Two requests that see the same change race for it: the store lets one of them win.
 */
interface LowStockStateStore
{
    public function situation(string $sku, string $location): ?LowStockSituation;

    /**
     * Replaces the situation kept, only if it is still $from; null stands for no situation kept. The comparison and the
     * write are one operation of the store, such as an UPDATE with $from in its WHERE clause.
     *
     * @return bool whether this call changed it: false when another request did meanwhile
     */
    public function change(string $sku, string $location, ?LowStockSituation $from, ?LowStockSituation $to): bool;
}
