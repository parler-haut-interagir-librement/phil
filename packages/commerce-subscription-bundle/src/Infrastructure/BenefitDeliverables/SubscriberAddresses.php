<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Infrastructure\BenefitDeliverables;

use Override;
use Phil\BenefitDeliverables\Contract\DeliveryAddressProvider;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\DeliveryAddress;

/**
 * The postal addresses of the members owed a benefit, for the shipping exports of phil/benefit-deliverables: the
 * member is the subscriber, and their address the one their subscription ships to now, not the copy frozen in an order.
 *
 * Of several subscriptions with an address, the newest that grants access answers, or the newest when none does: a
 * benefit still owed for the last period of a subscription since ended ships until that address is erased. The
 * delivery method and the telephone number stay here.
 */
final readonly class SubscriberAddresses implements DeliveryAddressProvider
{
    public function __construct(
        private SubscriptionRepository $subscriptions,
    ) {
    }

    #[Override]
    public function addressesOf(array $members): array
    {
        $current = [];
        $others = [];

        // Oldest first: the newest of each kind is kept last.
        foreach ($this->subscriptions->forSubscribers($members) as $subscription) {
            $delivery = $subscription->deliveryAddress();

            if (!$delivery instanceof DeliveryAddress) {
                continue;
            }

            if ($subscription->grantsAccess()) {
                $current[$subscription->subscriber] = $delivery->address;
            } else {
                $others[$subscription->subscriber] = $delivery->address;
            }
        }

        // A union keeps numeric identifiers as keys, which array_merge() would renumber.
        return $current + $others;
    }
}
