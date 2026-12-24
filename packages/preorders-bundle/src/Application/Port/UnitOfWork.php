<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Application\Port;

/**
 * Writes a pre-order and its deferred sale together, or neither: the sale is changed in memory by the commerce core,
 * the pre-order written by the store. `Infrastructure\Doctrine\DoctrineUnitOfWork` does it in a transaction of the ORM.
 */
interface UnitOfWork
{
    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;
}
