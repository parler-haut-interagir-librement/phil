<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;

final class InMemorySubscriptions implements SubscriptionRepository
{
    /** @var array<string, Subscription> */
    public array $subscriptions = [];

    #[Override]
    public function find(string $id): ?Subscription
    {
        return $this->subscriptions[$id] ?? null;
    }

    #[Override]
    public function forSubscriber(string $subscriber): array
    {
        return $this->forSubscribers([$subscriber]);
    }

    #[Override]
    public function forSubscribers(array $subscribers): array
    {
        return array_values(array_filter($this->subscriptions, static fn (Subscription $subscription): bool => \in_array($subscription->subscriber, $subscribers, true)));
    }

    #[Override]
    public function periodOverBy(DateTimeImmutable $at, ?int $limit = null): array
    {
        return \array_slice(array_values(array_filter($this->subscriptions, static fn (Subscription $subscription): bool => \in_array($subscription->state(), [SubscriptionState::Active, SubscriptionState::PastDue], true) && $subscription->periodEnd() <= $at)), 0, $limit);
    }

    #[Override]
    public function pendingWithoutOrder(?int $limit = null): array
    {
        return [];
    }

    #[Override]
    public function pendingCreatedBefore(DateTimeImmutable $before, ?int $limit = null): array
    {
        return [];
    }

    #[Override]
    public function unpaidSince(DateTimeImmutable $unpaidBefore, DateTimeImmutable $pastDueBefore, ?int $limit = null, ?string $afterId = null): array
    {
        return [];
    }

    #[Override]
    public function add(Subscription $subscription): void
    {
        $this->subscriptions[$subscription->id] = $subscription;
    }
}
