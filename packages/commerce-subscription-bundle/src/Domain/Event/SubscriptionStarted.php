<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Domain\Event;

use DateTimeImmutable;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;

/**
 * A subscription was taken out, or a gift redeemed. It may not grant access yet: `$state` is pending until its first
 * period is paid, trialing in a trial, active when free or given.
 */
final readonly class SubscriptionStarted extends SubscriptionEvent
{
    public function __construct(
        string $subscriptionId,
        string $subscriber,
        string $offerCode,
        public SubscriptionState $state,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($subscriptionId, $subscriber, $offerCode, $occurredAt);
    }
}
