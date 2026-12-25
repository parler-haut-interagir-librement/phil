<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Contract;

use DateTimeImmutable;
use Phil\DigitalDownloads\Entitlement;

/**
 * Where rights and download pages are kept. A right is never deleted: a refund marks it revoked,
 * which may be taken back.
 */
interface EntitlementStore
{
    /**
     * Keeps the right, unless the same order already granted the same product: that one is returned instead, in one
     * atomic step, so that a payment notified twice grants once.
     */
    public function add(Entitlement $entitlement): Entitlement;

    public function find(string $id): ?Entitlement;

    /**
     * The rights delivered to the address, revoked ones included, newest first, then by identifier.
     *
     * @return list<Entitlement>
     */
    public function forEmail(string $email): array;

    /**
     * The rights the order granted, oldest first, then by identifier.
     *
     * @return list<Entitlement>
     */
    public function forOrder(string $order): array;

    /**
     * The addresses that hold a right to the product not revoked, each once.
     *
     * @return list<string>
     */
    public function owners(string $product): array;

    /**
     * Marks the right revoked, unless it is already.
     */
    public function revoke(string $id, DateTimeImmutable $at): void;

    /**
     * Takes back the revocation of the right, if it has one.
     */
    public function restore(string $id): void;

    /**
     * Keeps the hash of the secret of the address's download page, in place of the previous one.
     */
    public function savePage(string $email, string $hash, DateTimeImmutable $at): void;

    /**
     * The address whose download page has this hash, if any.
     */
    public function pageOwner(string $hash): ?string;
}
