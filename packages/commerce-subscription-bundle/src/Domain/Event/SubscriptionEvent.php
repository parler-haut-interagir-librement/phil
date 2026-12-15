<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\DddBundle\Domain\Event\DomainEvent;

/**
 * A fact of a subscription, with identifiers only: a listener — an activity feed, a mailing, a loyalty programme —
 * reads what else it needs from its own store. `Subscriptions` and `Gifts` dispatch each one by its class, when given
 * an event dispatcher, before the application flushes: a listener that must act only once the change is stored
 * defers its work until the application has committed.
 */
abstract readonly class SubscriptionEvent implements DomainEvent
{
    /**
     * @param string $subscriber the application's id of the subscriber, an account or a tenant
     * @param string $offerCode  the tier the subscription is at once the fact is done
     */
    public function __construct(
        public string $subscriptionId,
        public string $subscriber,
        public string $offerCode,
        private DateTimeImmutable $occurredAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
