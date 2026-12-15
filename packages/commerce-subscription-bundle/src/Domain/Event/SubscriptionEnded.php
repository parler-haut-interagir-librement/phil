<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Domain\Event;

use DateTimeImmutable;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;

/**
 * A subscription is over: it grants nothing more, and is never renewed.
 */
final readonly class SubscriptionEnded extends SubscriptionEvent
{
    public function __construct(
        string $subscriptionId,
        string $subscriber,
        string $offerCode,
        public SubscriptionEnding $reason,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($subscriptionId, $subscriber, $offerCode, $occurredAt);
    }
}
