<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Subscription;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceSubscriptionBundle\Application\OfferSellables;
use Phil\CommerceSubscriptionBundle\Application\OrderedLine;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharge;
use Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharges;

/**
 * Recognizes the lines by which phil/commerce-subscription-bundle orders the months of a pledge, for what they charged.
 */
final readonly class SubscriptionCharges implements PledgeCharges
{
    public function __construct(
        private SubscriptionRepository $subscriptions,
        private PledgeRepository $pledges,
    ) {
    }

    #[Override]
    public function chargeOf(Order $order, OrderLine $line): ?PledgeCharge
    {
        if (OfferSellables::SUBSCRIPTION_TYPE !== $line->reference->type) {
            return null;
        }

        $subscription = $this->subscriptions->find($line->reference->id);
        $id = $subscription instanceof Subscription ? SubscriptionBilling::pledgeOf($subscription->offerCode()) : null;
        $pledge = null === $id ? null : $this->pledges->find($id);

        return $pledge instanceof Pledge ? new PledgeCharge($pledge, OrderedLine::base($order, $line->reference)) : null;
    }
}
