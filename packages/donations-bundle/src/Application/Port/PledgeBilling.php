<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Application\Port;

use DateTimeImmutable;
use Phil\DonationsBundle\Domain\Donation\Pledge;

/**
 * Takes the monthly charges of a pledge over from the application. `Infrastructure\Subscription\SubscriptionBilling`
 * leaves them to phil/commerce-subscription-bundle.
 */
interface PledgeBilling
{
    /**
     * Charges the pledge from its next due date on. Opening a pledge billed already changes nothing.
     *
     * @param string|null $label what the donor gives to, in their language, as the line of the first gift says it
     *
     * @return string|null what bills the pledge, which `Pledge::billThrough()` keeps; null when the application is to
     *                     charge it, for a guest for instance
     */
    public function open(Pledge $pledge, ?string $label = null): ?string;

    /**
     * Stops charging the pledge, paused or cancelled. A pledge nothing bills is left alone.
     */
    public function close(Pledge $pledge, DateTimeImmutable $at): void;
}
