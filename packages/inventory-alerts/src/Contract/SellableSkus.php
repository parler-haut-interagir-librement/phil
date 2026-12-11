<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\Contract;

/**
 * Whether a SKU is on sale: the catalogue of the application, through an adapter. An alert sent for a SKU that is
 * hidden, withdrawn or not orderable would send the customer to a page where they cannot buy it.
 */
interface SellableSkus
{
    /**
     * Whether the SKU is offered and orderable now, where the alerts send the customer.
     */
    public function isSellable(string $sku): bool;
}
