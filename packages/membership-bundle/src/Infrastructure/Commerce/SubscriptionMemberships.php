<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Infrastructure\Commerce;

use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionRenewed;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Domain\Level\LevelCatalog;
use Phil\MembershipBundle\Domain\Level\MembershipLevel;
use Phil\MembershipBundle\Domain\Membership\Source;

/**
 * Dues paid by a subscription of phil/commerce-subscription-bundle: each paid period of an offer a level names grants
 * or extends the subscriber's membership to the period's end; the end of the subscription cancels that membership
 * only, whatever else the member holds.
 *
 * A change of tier takes effect with the next paid period, as the subscription's does.
 */
final readonly class SubscriptionMemberships
{
    public function __construct(
        private Memberships $memberships,
        private LevelCatalog $levels,
    ) {
    }

    public function onRenewed(SubscriptionRenewed $event): void
    {
        $level = $this->levels->paidBy($event->offerCode);

        if ($level instanceof MembershipLevel) {
            $this->memberships->extendFromSource(Source::subscription($event->subscriptionId), $event->subscriber, $level->code, $event->periodEnd, $event->occurredAt());
        }
    }

    public function onEnded(SubscriptionEnded $event): void
    {
        $this->memberships->endFromSource(Source::subscription($event->subscriptionId), $event->occurredAt());
    }
}
