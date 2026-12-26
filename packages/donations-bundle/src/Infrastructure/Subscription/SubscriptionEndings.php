<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Subscription;

use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;

/**
 * Follows the end of a subscription that billed a pledge: cancelled by the donor from their subscriptions, the pledge is
 * cancelled; ended by its failed payments, it is paused, and the donor resumes it with another card. A pledge paused,
 * cancelled or billed anew since is left as it is.
 */
final readonly class SubscriptionEndings
{
    public function __construct(
        private PledgeRepository $pledges,
    ) {
    }

    public function __invoke(SubscriptionEnded $event): void
    {
        $id = SubscriptionBilling::pledgeOf($event->offerCode);
        $pledge = null === $id ? null : $this->pledges->find($id);

        if (!$pledge instanceof Pledge || PledgeStatus::Active !== $pledge->status() || $pledge->subscription() !== $event->subscriptionId) {
            return;
        }

        if (SubscriptionEnding::PaymentFailed === $event->reason) {
            $pledge->pause();
        } else {
            $pledge->cancel($event->occurredAt());
        }

        $this->pledges->add($pledge);
    }
}
