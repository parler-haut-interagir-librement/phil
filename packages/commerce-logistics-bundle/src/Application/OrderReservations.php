<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceLogisticsBundle\Application\Contract\StockLocks;

/**
 * Reserves the stock of an order as it is placed, for a module that sells to several buyers at once: in one database
 * transaction, `lock()`, then place the order — the cart review then counts the units really left —, then `reserve()`.
 */
final readonly class OrderReservations
{
    public function __construct(
        private Stock $stock,
        private StockLocks $locks,
    ) {
    }

    /**
     * Makes the other orders for the same products wait until the transaction under way ends.
     */
    public function lock(Order $order): void
    {
        $skus = [];

        foreach ($order->lines() as $line) {
            if ('product' === $line->reference->type) {
                $skus[] = $line->reference->id;
            }
        }

        if ([] !== $skus) {
            $this->locks->lock(array_values(array_unique($skus)));
        }
    }

    /**
     * @see Stock::reserve()
     */
    public function reserve(Order $order, DateTimeImmutable $at): void
    {
        $this->stock->reserve($order, $at);
    }
}
