<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application\Contract;

use Closure;

/**
 * Runs the writes of one change together: a recognition that reveals serial voting is recorded with the annulment of
 * the others, or not at all.
 */
interface LedgerTransactionInterface
{
    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function run(Closure $work): mixed;
}
