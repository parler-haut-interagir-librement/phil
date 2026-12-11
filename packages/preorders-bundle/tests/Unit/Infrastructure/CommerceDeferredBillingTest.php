<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Deferred\DeferredSaleState;
use Phil\CommerceBundle\Domain\Deferred\StockCommitment;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PreordersBundle\Application\Port\BillingOutcome;
use Phil\PreordersBundle\Infrastructure\Commerce\CommerceDeferredBilling;
use Phil\PreordersBundle\Tests\Fixtures\Commerce;
use Phil\PreordersBundle\Tests\Fixtures\Orders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CommerceDeferredBilling::class)]
#[CoversClass(BillingOutcome::class)]
final class CommerceDeferredBillingTest extends TestCase
{
    private DateTimeImmutable $at;

    private Payments $payments;

    private DeferredSales $sales;

    private int $notifications = 0;

    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-01 10:00:00');
        $commerce = new Commerce();
        $this->payments = new Payments([$commerce], $commerce);
        $this->sales = new DeferredSales($commerce, $this->payments);
    }

    public function testAPreorderPaysItsDepositThenItsBalanceAtRelease(): void
    {
        $billing = new CommerceDeferredBilling($this->sales);
        $order = Orders::placed('1');

        $billing->open($order, Deposit::share(2_000), $this->at);

        $sale = $this->sales->find('1');
        self::assertNotNull($sale);
        self::assertFalse($sale->isStockCommitted());
        self::assertSame(200, $billing->amountDue($order)->minorUnits);

        $this->pay($order, 200);
        $this->sales->recordPayments($order, $this->at);

        self::assertSame(BillingOutcome::Called, $billing->bill('1', $this->at));
        self::assertSame(DeferredSaleState::BalanceDue, $sale->state());
        self::assertSame(800, $billing->amountDue($order)->minorUnits);
        self::assertSame(BillingOutcome::Called, $billing->bill('1', $this->at));
    }

    public function testTheStockMayBeHeldOnTheOrder(): void
    {
        new CommerceDeferredBilling($this->sales, StockCommitment::OnOrder)->open(Orders::placed('1'), Deposit::none(), $this->at);

        self::assertTrue($this->sales->find('1')?->isStockCommitted());
    }

    public function testWithoutDepositTheBalanceIsCalledAtRelease(): void
    {
        $billing = new CommerceDeferredBilling($this->sales);
        $billing->open(Orders::placed('1'), Deposit::none(), $this->at);

        self::assertSame(BillingOutcome::Called, $billing->bill('1', $this->at));
    }

    public function testAPreorderPaidInFullHasNothingLeftToPay(): void
    {
        $billing = new CommerceDeferredBilling($this->sales);
        $order = Orders::placed('1');
        $billing->open($order, Deposit::share(2_000), $this->at);
        $this->pay($order, 1_000);
        $this->sales->recordPayments($order, $this->at);

        self::assertSame(BillingOutcome::Paid, $billing->bill('1', $this->at));
    }

    public function testAnUnpaidDepositOrAnUnknownSaleCallsNothing(): void
    {
        $billing = new CommerceDeferredBilling($this->sales);
        $billing->open(Orders::placed('1'), Deposit::share(2_000), $this->at);

        self::assertSame(BillingOutcome::Unpaid, $billing->bill('1', $this->at));
        self::assertSame(DeferredSaleState::AwaitingDeposit, $this->sales->find('1')?->state());
        self::assertSame(BillingOutcome::Unpaid, $billing->bill('2', $this->at));
    }

    public function testCancellingGivesUpAnOpenSaleOnlyAndOnce(): void
    {
        $billing = new CommerceDeferredBilling($this->sales);
        $billing->open(Orders::placed('1'), Deposit::share(2_000), $this->at);

        $billing->cancel('1', $this->at);
        self::assertSame(DeferredSaleState::Cancelled, $this->sales->find('1')?->state());

        $billing->cancel('1', $this->at);
        $billing->cancel('2', $this->at);
        self::assertSame(BillingOutcome::Unpaid, $billing->bill('1', $this->at));
        self::assertNull($this->sales->find('2'));
    }

    public function testThePriceGuaranteedCapsWhatTheCoreAsks(): void
    {
        $billing = new CommerceDeferredBilling($this->sales);
        $order = Orders::placed('1', ['box' => 2]);
        $billing->open($order, Deposit::share(2_000), $this->at);

        $billing->guaranteePrice($order, Money::of(1_800, Currency::of('CAD')), $this->at);
        $billing->guaranteePrice($order, Money::of(1_500, Currency::of('CAD')), $this->at);
        self::assertEquals(Money::of(1_500, Currency::of('CAD')), $this->sales->find('1')?->priceCeiling());

        $this->pay($order, 400);
        $this->sales->recordPayments($order, $this->at);
        $billing->bill('1', $this->at);
        self::assertSame(1_100, $billing->amountDue($order)->minorUnits);
    }

    public function testAClosedOrUnknownSaleKeepsItsPrice(): void
    {
        $billing = new CommerceDeferredBilling($this->sales);
        $order = Orders::placed('1');
        $billing->open($order, Deposit::none(), $this->at);
        $billing->cancel('1', $this->at);

        $billing->guaranteePrice($order, Money::of(500, Currency::of('CAD')), $this->at);
        $billing->guaranteePrice(Orders::placed('2'), Money::of(500, Currency::of('CAD')), $this->at);

        self::assertNull($this->sales->find('1')?->priceCeiling());
        self::assertNull($this->sales->find('2'));
    }

    private function pay(Order $order, int $minorUnits): void
    {
        [$payment] = $this->payments->start($order, 'card', $this->at, Money::of($minorUnits, Currency::of('CAD')));
        $payment->apply(PaymentNotification::of('n'.++$this->notifications, (string) $payment->externalReference(), PaymentEvent::Captured));
    }
}
