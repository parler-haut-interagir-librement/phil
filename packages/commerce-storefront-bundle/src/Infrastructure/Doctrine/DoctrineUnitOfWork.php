<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;

/**
 * Commits a step by flushing the entity manager: the order, the cart and the checkout in one transaction.
 */
final readonly class DoctrineUnitOfWork implements UnitOfWork
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function commit(): void
    {
        $this->entityManager->flush();
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $this->entityManager->wrapInTransaction(static fn (): mixed => $work());
    }
}
