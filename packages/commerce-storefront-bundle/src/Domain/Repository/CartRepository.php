<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;

/**
 * Finds and stores the carts of browsers. `Infrastructure\Doctrine\DoctrineCartRepository` is the Doctrine adapter.
 */
interface CartRepository
{
    public function find(string $tokenHash): ?Cart;

    public function add(Cart $cart): void;

    public function remove(Cart $cart): void;

    /**
     * The carts nobody touched since the moment and never taken to checkout, oldest first, at most `$limit`.
     *
     * @param positive-int $limit
     *
     * @return list<Cart>
     */
    public function idleSince(DateTimeImmutable $before, int $limit): array;
}
