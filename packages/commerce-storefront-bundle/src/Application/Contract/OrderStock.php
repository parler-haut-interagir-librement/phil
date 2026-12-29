<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;

/**
 * Sets the stock of an order aside as it is placed. `Infrastructure\Logistics\LogisticsOrderStock` answers for
 * `phil/commerce-logistics-bundle`; a store without it reserves nothing. Both methods run in the transaction that
 * stores the placement.
 */
interface OrderStock
{
    /**
     * Makes the other orders for the same products wait until the transaction ends. Called before the order is reviewed
     * a last time and placed: the review then counts what is really left.
     */
    public function lock(Order $order): void;

    /**
     * Reserves the units of the order just placed.
     */
    public function reserve(Order $order, DateTimeImmutable $at): void;
}
