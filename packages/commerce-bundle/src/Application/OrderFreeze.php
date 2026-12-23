<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application;

use Phil\CommerceBundle\Application\Contract\FrozenOrders;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Model\Order;

/**
 * Whether an order is frozen by a module or the application. Only a cart changes, so refusing to make a frozen order a
 * cart again refuses every change of its lines and of its total; cancelling it stays open.
 */
final readonly class OrderFreeze
{
    /**
     * @param iterable<FrozenOrders> $holders
     */
    public function __construct(
        private iterable $holders = [],
    ) {
    }

    public function isFrozen(Order $order): bool
    {
        foreach ($this->holders as $holder) {
            if ($holder->isFrozen($order->number)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws OrderLocked when the order is frozen
     */
    public function check(Order $order): void
    {
        if ($this->isFrozen($order)) {
            throw OrderLocked::frozen($order->number);
        }
    }
}
