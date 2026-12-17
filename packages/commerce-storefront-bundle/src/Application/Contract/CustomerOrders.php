<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

/**
 * The orders of a customer, for their account: the core finds an order by its number only.
 * `Infrastructure\Doctrine\DbalCustomerOrders` reads the core's table on DBAL.
 */
interface CustomerOrders
{
    public const int MAX_LIMIT = 100;

    /**
     * The numbers of the customer's placed or cancelled orders, newest number first, after the cursor, at most `$limit`.
     *
     * @param int $limit the most numbers, brought within 1 to `MAX_LIMIT` by the adapter
     *
     * @return list<string>
     */
    public function numbersOf(string $customer, ?string $after, int $limit): array;
}
