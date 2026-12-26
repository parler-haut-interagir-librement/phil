<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Contract;

/**
 * One database transaction around the owner registry's write and the store's: a resource then never changes hands
 * without its transfer on record, nor the other way round. Both must write on the connection it opens.
 */
interface TransactionInterface
{
    /**
     * Runs the work, keeps what it wrote when it returns, and undoes it when it throws; the exception comes through.
     *
     * @param callable(): void $work
     */
    public function run(callable $work): void;
}
