<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Domain\Exception\LockLost;
use Throwable;

/**
 * `EntityManagerInterface::wrapInTransaction()` for an operation that begins with a lock, run again from the start when
 * the lock is lost: a second refund granted at once then counts the first one on MariaDB 11.8 as it does on MySQL.
 *
 * **Nothing is done twice**: only `LockLost` is retried, which a lock throws before anything is decided, and never once
 * the operation asked the entity manager to store something — two refunds granted by one operation, the second of
 * which loses its lock, are not granted again. Every other exception rolls back and closes the entity manager, as
 * `wrapInTransaction()` does.
 *
 * What the lost attempt read is detached, so that the next one reads it anew: the operation finds the entities it works
 * on itself, rather than being given them.
 */
final readonly class RetriedTransaction
{
    /** The times an operation is run, the first one included. */
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @template T
     *
     * @param Closure(): T $operation reads what it works on, takes its lock, and stores nothing outside the entity
     *                                manager before it
     *
     * @return T
     *
     * @throws LockLost when the lock is still lost at the last attempt, or lost once inside a transaction already open,
     *                  which only its owner can begin again
     */
    public function run(Closure $operation): mixed
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            return $this->entityManager->wrapInTransaction(static fn (): mixed => $operation());
        }

        $pending = $this->entityManager->getUnitOfWork()->getScheduledEntityInsertions();
        $held = $this->managed();

        for ($attempt = 1;; ++$attempt) {
            $this->entityManager->beginTransaction();

            try {
                $result = $operation();
                $this->entityManager->flush();
                $this->entityManager->commit();

                return $result;
            } catch (Throwable $throwable) {
                $again = $throwable instanceof LockLost
                    && $attempt < self::MAX_ATTEMPTS
                    && $pending === $this->entityManager->getUnitOfWork()->getScheduledEntityInsertions();

                if (!$again) {
                    $this->entityManager->close();
                }

                if ($this->entityManager->getConnection()->isTransactionActive()) {
                    $this->entityManager->rollback();
                }

                if (!$again) {
                    throw $throwable;
                }

                array_map($this->entityManager->detach(...), array_diff_key($this->managed(), $held));
            }
        }
    }

    /**
     * @return array<int, object> the entities the entity manager holds, by object identifier
     */
    private function managed(): array
    {
        $managed = [];

        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap() as $entities) {
            foreach ($entities as $entity) {
                $managed[spl_object_id($entity)] = $entity;
            }
        }

        return $managed;
    }
}
