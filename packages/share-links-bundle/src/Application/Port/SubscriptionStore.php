<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Application\Port;

use Phil\ShareLinksBundle\Application\Subscription\Subscription;

/**
 * Where the subscriptions of the readers are kept, stopped ones included until their link is deleted.
 */
interface SubscriptionStore
{
    /**
     * Saves a new subscription, or replaces the one with the same id.
     */
    public function save(Subscription $subscription): void;

    public function findByTokenHash(string $tokenHash): ?Subscription;

    public function findByEmail(string $linkId, string $emailKey): ?Subscription;

    /**
     * @return list<Subscription> the confirmed subscriptions of the link, oldest first
     */
    public function confirmedFor(string $linkId): array;
}
