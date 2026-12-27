<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Fixtures;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\Money\Money;
use Phil\PreordersBundle\Application\Port\BillingOutcome;
use Phil\PreordersBundle\Application\Port\DeferredBilling;
use Throwable;

/**
 * A billing that records what it was asked, and answers each bill as told (called by default).
 */
final class RecordingBilling implements DeferredBilling
{
    /** @var list<string> */
    public array $calls = [];

    /** @var list<string> the prices guaranteed, apart from the calls that move the sale */
    public array $guarantees = [];

    /** @var array<array-key, BillingOutcome> */
    public array $outcomes = [];

    /** @var array<array-key, Money> what the core asks, by order number; the order's total by default */
    public array $due = [];

    /** @var array<array-key, Throwable> what billing, or cancelling, the order throws */
    public array $failures = [];

    #[Override]
    public function open(Order $order, Deposit $deposit, DateTimeImmutable $at): void
    {
        $this->calls[] = 'open '.$order->number.' '.$at->format('H:i');
    }

    #[Override]
    public function guaranteePrice(Order $order, Money $announcedTotal, DateTimeImmutable $at): void
    {
        $this->guarantees[] = $order->number.' '.$announcedTotal->toDecimal().' '.$at->format('H:i');
    }

    #[Override]
    public function bill(string $orderNumber, DateTimeImmutable $at): BillingOutcome
    {
        $this->calls[] = 'bill '.$orderNumber.' '.$at->format('H:i');

        $this->fail($orderNumber);

        return $this->outcomes[$orderNumber] ?? BillingOutcome::Called;
    }

    #[Override]
    public function cancel(string $orderNumber, DateTimeImmutable $at): void
    {
        $this->calls[] = 'cancel '.$orderNumber.' '.$at->format('H:i');
        $this->fail($orderNumber);
    }

    #[Override]
    public function amountDue(Order $order): Money
    {
        return $this->due[$order->number] ?? $order->total();
    }

    private function fail(string $orderNumber): void
    {
        if (isset($this->failures[$orderNumber])) {
            throw $this->failures[$orderNumber];
        }
    }
}
