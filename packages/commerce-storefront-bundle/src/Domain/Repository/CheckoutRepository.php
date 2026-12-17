<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;

/**
 * Finds and stores the details buyers gave at checkout. `Infrastructure\Doctrine\DoctrineCheckoutRepository` is the
 * Doctrine adapter.
 */
interface CheckoutRepository
{
    public function find(string $orderNumber): ?Checkout;

    public function add(Checkout $checkout): void;

    /**
     * The checkouts placed before the moment whose details are not forgotten yet, oldest first, at most `$limit`.
     *
     * @param positive-int $limit
     *
     * @return list<Checkout>
     */
    public function placedBefore(DateTimeImmutable $before, int $limit): array;
}
