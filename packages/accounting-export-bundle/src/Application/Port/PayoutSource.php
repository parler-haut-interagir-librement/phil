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
     * The payouts deposited from one day to another, both included, the oldest first.
     *
     * @return iterable<Payout>
     */
    public function payouts(DateTimeImmutable $from, DateTimeImmutable $to): iterable;
}
