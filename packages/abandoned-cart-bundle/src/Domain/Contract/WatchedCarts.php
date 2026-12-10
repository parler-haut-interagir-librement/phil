<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;

/**
 * Where the watched carts are kept, one per order number. A cart found here and changed is stored by `save()`.
 */
interface WatchedCarts
{
    public function find(string $orderNumber): ?WatchedCart;

    public function save(WatchedCart $cart): void;

    public function remove(string $orderNumber): void;

    /**
     * The carts watched for an address, ordered by number: what an access or an erasure request about it finds.
     *
     * @return list<WatchedCart>
     */
    public function ofAddress(EmailAddress $address): array;

    public function findByReopenHash(string $hash): ?WatchedCart;

    public function findByUnsubscribeHash(string $hash): ?WatchedCart;

    /**
     * The open carts last changed at `$idleSince` or before, the longest left first, `$limit` at most.
     *
     * @return list<WatchedCart>
     */
    public function due(DateTimeImmutable $idleSince, int $limit): array;

    /**
     * The order numbers of the carts that may go, `$limit` at most: those ended without a reminder, and those
     * reminded before `$remindedBefore`.
     *
     * @return list<string>
     */
    public function purgeable(DateTimeImmutable $remindedBefore, int $limit): array;
}
