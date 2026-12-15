<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A period was added to a subscription: paid by its order, or free. The first period paid is one too, `$periodsPaid`
 * at 1.
 *
 * A change of tier paid within a period adds none, and dispatches nothing.
 */
final readonly class SubscriptionRenewed extends SubscriptionEvent
{
    /**
     * @param string|null $orderNumber the order that paid the period; `null` for a free one
     */
    public function __construct(
        string $subscriptionId,
        string $subscriber,
        string $offerCode,
        public int $periodsPaid,
        public DateTimeImmutable $periodEnd,
        public ?string $orderNumber,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($subscriptionId, $subscriber, $offerCode, $occurredAt);
    }
}
