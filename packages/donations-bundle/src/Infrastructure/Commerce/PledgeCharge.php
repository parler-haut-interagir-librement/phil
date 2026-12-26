<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Commerce;

use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\Money\Money;

/**
 * A month of a pledge charged by a line of an order that is not a `donation` line.
 */
final readonly class PledgeCharge
{
    public function __construct(
        public Pledge $pledge,
        public Money $amount,
    ) {
    }
}
