<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Integration\CommerceSubscription;

use DateTimeZone;
use Override;
use Phil\CommerceSubscriptionBundle\Application\FeatureAccess;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Entitlement\Grant;
use Psr\Clock\ClockInterface;

/**
 * The features of a person's subscriptions, as `FeatureAccess` of `phil/commerce-subscription-bundle` reads them — their
 * own, those of their organizations, those kept while a payment is past due —, as grants of the source `subscription`.
 *
 * `FeatureAccess` tells which features a person holds now, not since when: each grant starts at the beginning of the
 * current day, in UTC, and has no end. A condition `access.feature` with `after_days` above zero therefore never opens
 * on a subscription, and one with `for_days` never closes while the subscription holds the feature; an opening by
 * seniority reads a source that knows the start, such as the application's enrolments.
 */
final readonly class SubscriptionEntitlements implements Entitlements
{
    public const string SOURCE = 'subscription';

    public function __construct(
        private FeatureAccess $features,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function grantsOf(string $subject): array
    {
        $today = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0);
        $grants = [];

        // Every feature name an offer accepts is an identifier a grant accepts.
        foreach ($this->features->features($subject) as $feature) {
            $grants[] = new Grant($feature, $today, null, self::SOURCE);
        }

        return $grants;
    }
}
