<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Domain\Event;

use DateTimeImmutable;

/**
 * The payment of a subscription's period failed: what a dunning email listens to. `$failedPayments` counts the
 * failures since the last payment; the last one allowed is followed by a `SubscriptionEnded`.
 *
 * The failed payment of a change of tier only gives the change up, and dispatches nothing.
 */
final readonly class SubscriptionPaymentFailed extends SubscriptionEvent
{
    public function __construct(
        string $subscriptionId,
        string $subscriber,
        string $offerCode,
        public string $orderNumber,
        public int $failedPayments,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($subscriptionId, $subscriber, $offerCode, $occurredAt);
    }
}
