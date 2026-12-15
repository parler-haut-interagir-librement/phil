<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Application;

use DateTimeImmutable;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEvent;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionPaymentFailed;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionRenewed;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;

/**
 * A subscription as it was before a step, to tell what the step did. The facts are read from the subscription itself,
 * not from the path taken: a payment, a sweep and a cancellation that end it all tell it the same way.
 *
 * @internal
 */
final readonly class SubscriptionFacts
{
    private function __construct(
        private SubscriptionState $state,
        private int $periodsPaid,
        private int $failedPayments,
    ) {
    }

    public static function before(Subscription $subscription): self
    {
        return new self($subscription->state(), $subscription->periodsPaid(), $subscription->failedPayments());
    }

    /**
     * The events of what changed since, in the order it happened. A subscription the step ended after a failed payment
     * ended for that payment, whatever `$ending` says.
     *
     * @param string|null        $orderNumber the order whose payment the step reported
     * @param SubscriptionEnding $ending      why the subscription ended, if the step ended it
     *
     * @return list<SubscriptionEvent>
     */
    public function since(Subscription $subscription, DateTimeImmutable $at, ?string $orderNumber = null, SubscriptionEnding $ending = SubscriptionEnding::Cancelled): array
    {
        $events = [];
        $periodEnd = $subscription->periodEnd();

        if ($subscription->periodsPaid() > $this->periodsPaid && $periodEnd instanceof DateTimeImmutable) {
            $events[] = new SubscriptionRenewed($subscription->id, $subscription->subscriber, $subscription->offerCode(), $subscription->periodsPaid(), $periodEnd, $orderNumber, $at);
        }

        if ($subscription->failedPayments() > $this->failedPayments && null !== $orderNumber) {
            $events[] = new SubscriptionPaymentFailed($subscription->id, $subscription->subscriber, $subscription->offerCode(), $orderNumber, $subscription->failedPayments(), $at);
            $ending = SubscriptionEnding::PaymentFailed;
        }

        if (SubscriptionState::Ended === $subscription->state() && SubscriptionState::Ended !== $this->state) {
            $events[] = new SubscriptionEnded($subscription->id, $subscription->subscriber, $subscription->offerCode(), $ending, $at);
        }

        return $events;
    }
}
