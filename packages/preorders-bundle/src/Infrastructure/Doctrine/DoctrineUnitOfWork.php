<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\PreordersBundle\Application\Port\UnitOfWork;

/**
 * Runs the work in a transaction of the entity manager that keeps the deferred sales, flushed before it commits. The
 * pre-orders join it only when their store writes through the connection of that entity manager.
 */
final readonly class DoctrineUnitOfWork implements UnitOfWork
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $this->entityManager->wrapInTransaction(static fn (): mixed => $work());
    }
}
