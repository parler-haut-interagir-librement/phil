<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Infrastructure\Commerce;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Domain\Deferred\BalanceTrigger;
use Phil\CommerceBundle\Domain\Deferred\DeferredSaleState;
use Phil\CommerceBundle\Domain\Deferred\StockCommitment;
use Phil\CommerceBundle\Domain\Model\DeferredSale;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\DeferredSalePolicy;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\Money\Money;
use Phil\PreordersBundle\Application\Port\BillingOutcome;
use Phil\PreordersBundle\Application\Port\DeferredBilling;

/**
 * Pre-orders paid through the deferred sales of phil/commerce-bundle: the pre-order policy, its balance called by the
 * availability of the release, the stock committed on the order or on the balance as configured, the goods leaving
 * once settled, never above the price guaranteed. The core's events (`BalanceCalled`, `DeferredSaleCancelled`) tell
 * the application to charge or refund.
 */
final readonly class CommerceDeferredBilling implements DeferredBilling
{
    public function __construct(
        private DeferredSales $sales,
        private StockCommitment $commitment = StockCommitment::OnBalance,
    ) {
    }

    #[Override]
    public function open(Order $order, Deposit $deposit, DateTimeImmutable $at): void
    {
        $this->sales->open($order, DeferredSalePolicy::preorder($deposit, BalanceTrigger::Availability, $this->commitment), $at);
    }

    #[Override]
    public function guaranteePrice(Order $order, Money $announcedTotal, DateTimeImmutable $at): void
    {
        $sale = $this->sales->find($order->number);

        if ($sale instanceof DeferredSale && !$sale->state()->isClosed()) {
            $this->sales->guaranteePrice($order, $announcedTotal, $at);
        }
    }

    #[Override]
    public function bill(string $orderNumber, DateTimeImmutable $at): BillingOutcome
    {
        $this->sales->callBalance($orderNumber, BalanceTrigger::Availability, $at);

        return match ($this->sales->find($orderNumber)?->state()) {
            DeferredSaleState::Settled => BillingOutcome::Paid,
            DeferredSaleState::BalanceDue => BillingOutcome::Called,
            default => BillingOutcome::Unpaid,
        };
    }

    #[Override]
    public function cancel(string $orderNumber, DateTimeImmutable $at): void
    {
        $sale = $this->sales->find($orderNumber);

        if ($sale instanceof DeferredSale && !$sale->state()->isClosed()) {
            $this->sales->cancel($orderNumber, $at);
        }
    }

    #[Override]
    public function amountDue(Order $order): Money
    {
        return $this->sales->amountDue($order);
    }
}
