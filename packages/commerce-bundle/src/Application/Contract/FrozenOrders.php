<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Contract;

/**
 * Says which placed orders are held as they are — one paid in instalments until its last payment —: a module, or the
 * application, implements it. Autoconfiguration tags each implementation `phil_commerce.frozen_orders`; an order is
 * frozen as soon as one of them says so, and `OrderFreeze` then refuses to make it a cart again.
 */
interface FrozenOrders
{
    /**
     * `false` for an order this implementation does not know.
     */
    public function isFrozen(string $orderNumber): bool;
}
