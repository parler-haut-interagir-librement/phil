<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use Phil\PreordersBundle\Application\Port\UnitOfWork;

/**
 * Runs the work in a transaction of the entity manager that keeps the deferred sales, flushed before it commits. The
 * pre-orders join it only when their store writes through the connection of that entity manager.
 *
 * Doctrine closes an entity manager whose work failed. With the registry, it is reset, so that the next pre-order is
 * written: the entities loaded before are detached, and what was not flushed is lost.
 */
final readonly class DoctrineUnitOfWork implements UnitOfWork
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?ManagerRegistry $registry = null,
        private ?string $managerName = null,
    ) {
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        // A listener of the pre-order before, called outside the transaction, may have closed it too.
        $this->reopen();

        try {
            return $this->entityManager->wrapInTransaction(static fn (): mixed => $work());
        } finally {
            $this->reopen();
        }
    }

    private function reopen(): void
    {
        if (!$this->entityManager->isOpen()) {
            $this->registry?->resetManager($this->managerName);
        }
    }
}
