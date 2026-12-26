<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Commerce;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;

/**
 * Recognizes the lines by which another module charges the months of a pledge.
 */
interface PledgeCharges
{
    /**
     * The month the line charges, or null when it charges no pledge.
     */
    public function chargeOf(Order $order, OrderLine $line): ?PledgeCharge;
}
