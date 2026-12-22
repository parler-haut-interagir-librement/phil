<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

use Phil\CommerceBundle\Domain\Model\Order;

/**
 * The orders of a customer, for their account: the core finds an order by its number only.
 * `Infrastructure\Doctrine\DoctrineCustomerOrders` reads the core's orders with the ORM.
 */
interface CustomerOrders
{
    public const int MAX_LIMIT = 100;

    /**
     * The customer's placed or cancelled orders, the newest first, after the order the cursor numbers. They are read to be
     * shown: a change made to one of them is not stored.
     *
     * @param int $limit the most orders, brought within 1 to `MAX_LIMIT` by the adapter
     *
     * @return list<Order>
     */
    public function ordersOf(string $customer, ?string $after, int $limit): array;
}
