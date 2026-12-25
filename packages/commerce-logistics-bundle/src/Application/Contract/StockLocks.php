<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application\Contract;

/**
 * Makes two orders for the same products wait for each other, so that the second one counts what the first one took.
 */
interface StockLocks
{
    /**
     * Holds the stock levels of the SKUs until the transaction under way ends, and reads them again: what was loaded
     * before may be out of date. A change to one of them that is not flushed yet is lost.
     *
     * @param list<string> $skus
     */
    public function lock(array $skus): void;
}
