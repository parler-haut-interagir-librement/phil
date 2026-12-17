<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Subscription;

use Override;
use Phil\ShareLinksBundle\Application\Port\SubscriptionStore;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus;

/**
 * The subscriptions in memory, for tests and the `memory` store.
 */
final class InMemorySubscriptionStore implements SubscriptionStore
{
    /**
     * @var array<string, Subscription>
     */
    private array $subscriptions = [];

    #[Override]
    public function save(Subscription $subscription): void
    {
        $this->subscriptions[$subscription->id] = $subscription;
    }

    #[Override]
    public function findByTokenHash(string $tokenHash): ?Subscription
    {
        return array_find($this->subscriptions, static fn (Subscription $subscription): bool => hash_equals($subscription->tokenHash, $tokenHash));
    }

    #[Override]
    public function findByEmail(string $linkId, string $emailKey): ?Subscription
    {
        return array_find($this->subscriptions, static fn (Subscription $subscription): bool => $subscription->linkId === $linkId && $subscription->emailKey === $emailKey);
    }

    #[Override]
    public function confirmedFor(string $linkId): array
    {
        return array_values(array_filter(
            $this->subscriptions,
            static fn (Subscription $subscription): bool => $subscription->linkId === $linkId && SubscriptionStatus::Confirmed === $subscription->status,
        ));
    }
}
