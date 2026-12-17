<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

/**
 * Commits what a step changed — the order, the cart, the checkout — in one go. `Infrastructure\Doctrine\DoctrineUnitOfWork`
 * flushes the entity manager.
 */
interface UnitOfWork
{
    public function commit(): void;
}
