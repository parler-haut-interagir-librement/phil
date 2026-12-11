<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Application\Port;

use Closure;

/**
 * Runs a change in one transaction of the store, so that a trade-in read and saved again is not changed in between.
 */
interface TradeInTransactions
{
    /**
     * @template T
     *
     * @param Closure(): T $change
     *
     * @return T
     */
    public function run(Closure $change): mixed;
}
