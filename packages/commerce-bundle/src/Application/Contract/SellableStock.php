<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Contract;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * Says whether the stock still covers what a cart holds of a sellable, for the review before it is quoted or placed:
 * the logistics module, or the application, implements it. Autoconfiguration tags each implementation
 * `phil_commerce.sellable_stock`; a sellable no implementation tracks — a download, a service — is always covered.
 */
interface SellableStock
{
    /**
     * `true` for a reference this implementation does not track, so that several stocks add up.
     *
     * @param SellableReference $reference without a line's configuration: the configured lines of one sellable share
     *                                     its stock
     * @param int               $quantity  the units of every line of the order that sells it
     * @param Order             $order     the cart reviewed: what its number already holds — an order reopened — counts
     *                                     as covered
     */
    public function covers(SellableReference $reference, int $quantity, Order $order): bool;
}
