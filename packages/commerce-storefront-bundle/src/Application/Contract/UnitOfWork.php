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

    /**
     * Commits what the callable changes, and what was pending, in one transaction it runs in; nothing when it throws.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;
}
