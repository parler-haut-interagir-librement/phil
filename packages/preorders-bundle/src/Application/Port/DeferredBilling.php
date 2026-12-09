<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Application\Port;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\Money\Money;

/**
 * How a pre-order is paid later: the deferred sale of the commerce core, opened with the order and called when the
 * release comes out.
 */
interface DeferredBilling
{
    /**
     * Opens the deferred sale of the placed order: the deposit is due now, the balance at release.
     */
    public function open(Order $order, Deposit $deposit, DateTimeImmutable $at): void;

    /**
     * Calls the balance of the order now that its release is out.
     */
    public function bill(string $orderNumber, DateTimeImmutable $at): BillingOutcome;

    /**
     * Gives up the deferred sale of the order, if it is still open. What was paid is the application's to refund.
     */
    public function cancel(string $orderNumber, DateTimeImmutable $at): void;

    /**
     * What the core asks the buyer of the order now, before the price guarantee caps it.
     */
    public function amountDue(Order $order): Money;
}
