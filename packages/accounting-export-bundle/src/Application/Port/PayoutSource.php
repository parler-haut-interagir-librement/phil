<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Application\Port;

use DateTimeImmutable;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;

/**
 * The payouts of the payment processor, with their activity: read from its API or its reports by the application.
 */
interface PayoutSource
{
    /**
     * The payouts deposited from one day to another, both included, the oldest first. Each reference is given once.
     *
     * The command gives the two days at midnight UTC; the day of a payout is the one its own date reads.
     *
     * @return iterable<Payout>
     */
    public function payouts(DateTimeImmutable $from, DateTimeImmutable $to): iterable;
}
