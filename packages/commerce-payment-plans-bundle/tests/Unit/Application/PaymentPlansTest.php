<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Deferred\DeferredSaleState;
use Phil\CommerceBundle\Domain\Exception\DeferredSaleRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\DeferredSalePolicy;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommercePaymentPlansBundle\Application\ConfiguredTerms;
use Phil\CommercePaymentPlansBundle\Application\PaymentPlans;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\Event\InstalmentDeclined;
use Phil\CommercePaymentPlansBundle\Domain\Event\InstalmentPaid;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanCancelled;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanCompleted;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanDefaulted;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanEvent;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanOpened;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanChanged;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;
use Phil\CommercePaymentPlansBundle\Domain\PlanStatus;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\DbalPaymentPlans;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\PaymentPlanTables;
use Phil\CommercePaymentPlansBundle\Infrastructure\InMemory\InMemoryPaymentPlans;
use Phil\CommercePaymentPlansBundle\Tests\Fixtures\Commerce;
use Phil\CommercePaymentPlansBundle\Tests\Fixtures\Orders;
use Phil\CommercePaymentPlansBundle\Tests\Fixtures\RecordingDispatcher;
use Phil\CommercePaymentPlansBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

#[CoversClass(PaymentPlans::class)]
final class PaymentPlansTest extends TestCase
{
    use AssertsRefusal;

    private DateTimeImmutable $at;

    private Commerce $commerce;

    private Payments $payments;

    private DeferredSales $sales;

    private PaymentPlanRepository $store;

    private RecordingDispatcher $events;

    private PaymentPlans $plans;

    private int $notifications = 0;

    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-01 10:00:00');
        $commerce = new Commerce();
        $this->commerce = $commerce;
        $this->payments = new Payments([$commerce], $commerce);
        $this->sales = new DeferredSales($commerce, $this->payments);
        // A store that reads back copies: a change the service does not store again is lost, as in production.
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (PaymentPlanTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $connection->beginTransaction();
        $this->store = new DbalPaymentPlans($connection);
        $this->events = new RecordingDispatcher();
        $terms = new ConfiguredTerms([
            'three_months' => ['instalments' => 3, 'interval' => 'P1M', 'currency' => 'CAD', 'minimum' => '100.00', 'deadline' => null, 'grace_days' => 7],
            'large' => ['instalments' => 6, 'interval' => 'P1M', 'currency' => 'CAD', 'minimum' => '500.00', 'deadline' => null, 'grace_days' => 7],
        ]);
        $this->plans = new PaymentPlans($this->store, $terms, $this->sales, $this->payments, $commerce, $this->events);
    }

    public function testTheTermsOfferedFollowTheOrderTotal(): void
    {
        self::assertSame(['three_months'], array_map(static fn (PlanTerms $terms): string => $terms->name, $this->plans->offers(Orders::placed('1'), $this->at)));
        self::assertSame([], $this->plans->offers(Orders::placed('2', 9_999), $this->at));
    }

    public function testTheBuyerSeesTheScheduleBeforePaying(): void
    {
        $schedule = $this->plans->preview(Orders::placed('1'), 'three_months', $this->at);

        self::assertSame([3_334, 3_333, 3_333], array_map(static fn (Instalment $instalment): int => $instalment->amount->minorUnits, $schedule));
        self::assertNull($this->plans->find('1'), 'A preview opens nothing.');
    }

    public function testAPlanPutsTheGoodsAsideAndHoldsThemUntilTheLastInstalment(): void
    {
        $order = Orders::placed('1');

        $plan = $this->plans->open($order, 'three_months', $this->at);

        $sale = $this->sales->find('1');
        self::assertNotNull($sale);
        self::assertSame(3_334, $sale->deposit->minorUnits);
        self::assertTrue($sale->isStockCommitted());
        self::assertFalse($this->sales->mayFulfil('1'));
        self::assertSame('three_months', $this->plans->find('1')?->terms);
        self::assertSame('1', $plan->orderNumber);
        self::assertTrue($this->plans->isFrozen('1'));
        self::assertSame([PaymentPlanOpened::class], $this->events->classes());
        self::assertSame(3_334, $this->plans->amountDue('1', $this->at)->minorUnits);

        $this->pay($order, 3_334);
        self::assertSame(1, $this->plans->recordPayments($order, $this->at)?->paidInstalments());
        self::assertSame(1, $this->store->find('1')?->paidInstalments());

        self::assertSame(DeferredSaleState::AwaitingBalance, $sale->state());
        self::assertFalse($this->sales->mayFulfil('1'), 'Nothing ships before the last instalment.');
        self::assertSame([PaymentPlanOpened::class, InstalmentPaid::class], $this->events->classes());

        $this->pay($order, 6_666);
        $this->plans->recordPayments($order, new DateTimeImmutable('2027-02-01 10:00:00'));

        self::assertSame(PlanStatus::Completed, $this->plans->find('1')?->status());
        self::assertSame(DeferredSaleState::Settled, $sale->state());
        self::assertTrue($this->sales->mayFulfil('1'));
        self::assertFalse($this->plans->isFrozen('1'));
        self::assertSame([PaymentPlanOpened::class, InstalmentPaid::class, InstalmentPaid::class, InstalmentPaid::class, PaymentPlanCompleted::class], $this->events->classes());
        self::assertSame(PlanStatus::Completed, $this->store->find('1')?->status());
    }

    public function testADepositAlreadyPaidCountsWhenThePlanOpens(): void
    {
        $order = Orders::placed('1');
        $this->pay($order, 3_334);

        $plan = $this->plans->open($order, 'three_months', $this->at);

        self::assertSame(1, $plan->paidInstalments());
        self::assertSame(DeferredSaleState::AwaitingBalance, $this->sales->find('1')?->state());
        self::assertSame([PaymentPlanOpened::class, InstalmentPaid::class], $this->events->classes());
    }

    public function testAnOrderIsPaidInInstalmentsOnce(): void
    {
        $order = Orders::placed('1');
        $this->plans->open($order, 'three_months', $this->at);

        self::assertRefused(fn (): mixed => $this->plans->open($order, 'three_months', $this->at), 'The order 1 is already paid in instalments.');
    }

    public function testTheScheduleAcceptedOpensWhileItHolds(): void
    {
        $order = Orders::placed('1');
        $plans = $this->plansUntil('2027-02-01 10:00:00');
        $accepted = $this->amounts($plans->preview($order, 't', new DateTimeImmutable('2026-12-01 09:59:59')));

        self::assertCount(3, $plans->open($order, 't', $this->at, $accepted)->instalments);
    }

    public function testAScheduleTheDeadlineShortenedSinceItWasAcceptedOpensNothing(): void
    {
        $order = Orders::placed('1');
        $plans = $this->plansUntil('2027-02-01 10:00:00');
        $accepted = $this->amounts($plans->preview($order, 't', $this->at));

        self::assertRefused(static fn (): mixed => $plans->open($order, 't', new DateTimeImmutable('2026-12-01 10:00:01'), $accepted), 'The schedule of the order 1 is no longer the one accepted: show the new one.');
        self::assertNull($this->sales->find('1'));
        self::assertNull($plans->find('1'));
    }

    public function testAnotherTotalThanTheOneAcceptedOpensNothing(): void
    {
        $accepted = $this->amounts($this->plans->preview(Orders::placed('1'), 'three_months', $this->at));

        self::assertRefused(fn (): mixed => $this->plans->open(Orders::placed('1', 10_001), 'three_months', $this->at, $accepted), 'is no longer the one accepted');
    }

    public function testUnknownTermsOpenNothing(): void
    {
        try {
            $this->plans->open(Orders::placed('1'), 'weekly', $this->at);
            self::fail('Unknown terms are refused.');
        } catch (PaymentPlanRefused) {
        }

        self::assertNull($this->sales->find('1'));
        self::assertNull($this->plans->find('1'));
    }

    public function testTermsThatDoNotOfferThePlanOpenNothing(): void
    {
        try {
            $this->plans->open(Orders::placed('1'), 'large', $this->at);
            self::fail('An order below the minimum is refused.');
        } catch (PaymentPlanRefused) {
        }

        self::assertNull($this->sales->find('1'));
    }

    public function testAnOrderDeferredOtherwiseIsNotPaidInInstalments(): void
    {
        $order = Orders::placed('1');
        $this->sales->open($order, DeferredSalePolicy::layaway(Deposit::none(), 30), $this->at);

        try {
            $this->plans->open($order, 'three_months', $this->at);
            self::fail('An order has one deferred sale.');
        } catch (DeferredSaleRefused) {
        }

        self::assertNull($this->plans->find('1'));
        self::assertSame([], $this->events->dispatched);
    }

    public function testAnOrderWithoutPlanHasNothingToRecord(): void
    {
        self::assertNull($this->plans->recordPayments(Orders::placed('1'), $this->at));
        self::assertFalse($this->plans->isFrozen('1'));
    }

    public function testADeclinedChargeIsTold(): void
    {
        $order = $this->opened('1');
        $plan = $this->plans->recordDecline('1', $this->at);

        self::assertSame(PlanStatus::Active, $plan->status());
        $declined = $this->events->dispatched[1] ?? null;
        self::assertInstanceOf(InstalmentDeclined::class, $declined);
        self::assertSame(1, $declined->position);
        self::assertSame('1', $order->number);
    }

    public function testWithoutDispatcherNothingIsDispatched(): void
    {
        $plans = new PaymentPlans(new InMemoryPaymentPlans(), new ConfiguredTerms(['t' => ['instalments' => 2, 'interval' => 'P1M', 'currency' => 'CAD', 'minimum' => '0', 'deadline' => null, 'grace_days' => 0]]), $this->sales, $this->payments, $this->commerce);

        self::assertSame(PlanStatus::Active, $plans->open(Orders::placed('1'), 't', $this->at)->status());
        self::assertSame([], $this->events->dispatched);
    }

    public function testAListenerFindsThePlanStoredWhenItOpens(): void
    {
        $listener = new class($this->store) implements EventDispatcherInterface {
            /** @var list<string> each event, with the instalments paid of the plan stored when it came */
            public array $found = [];

            public function __construct(
                private readonly PaymentPlanRepository $store,
            ) {
            }

            #[Override]
            public function dispatch(object $event): object
            {
                if ($event instanceof PaymentPlanEvent) {
                    $this->found[] = $event::class.' '.($this->store->find($event->orderNumber)?->paidInstalments() ?? 'none');
                }

                return $event;
            }
        };
        $plans = new PaymentPlans($this->store, new ConfiguredTerms(['t' => ['instalments' => 2, 'interval' => 'P1M', 'currency' => 'CAD', 'minimum' => '0', 'deadline' => null, 'grace_days' => 0]]), $this->sales, $this->payments, $this->commerce, $listener);
        $order = Orders::placed('1');
        $this->pay($order, 5_000);

        $plans->open($order, 't', $this->at);

        self::assertSame([PaymentPlanOpened::class.' 1', InstalmentPaid::class.' 1'], $listener->found);
    }

    public function testADeclineIsKeptOnTheStoredPlan(): void
    {
        $this->opened('1');
        $this->plans->recordDecline('1', $this->at);

        self::assertSame(PlanStatus::Active, $this->store->find('1')?->status());
    }

    public function testAnUnknownOrderIsRefused(): void
    {
        self::assertRefused(fn (): mixed => $this->plans->recordDecline('9', $this->at), 'The order 9 is not paid in instalments.');
    }

    public function testTheAmountDueOfAnUnknownOrderIsRefused(): void
    {
        $this->expectException(PaymentPlanRefused::class);

        $this->plans->amountDue('9', $this->at);
    }

    public function testThePlansDueComeTheLongestDueFirst(): void
    {
        $first = $this->opened('1');
        $this->pay($first, 3_334);
        $this->plans->recordPayments($first, $this->at);
        $this->opened('2', new DateTimeImmutable('2026-12-15 10:00:00'));
        $this->opened('3', new DateTimeImmutable('2026-12-20 10:00:00'));

        self::assertSame(['2', '3'], $this->numbers($this->plans->due(new DateTimeImmutable('2026-12-31'))));
        self::assertSame(['2', '3', '1'], $this->numbers($this->plans->due(new DateTimeImmutable('2027-01-25'))));
        self::assertSame(['2'], $this->numbers($this->plans->due(new DateTimeImmutable('2027-01-25'), 1)));
        self::assertSame(['2'], $this->numbers($this->plans->due(new DateTimeImmutable('2027-01-25'), 0)), 'One plan at least.');
        self::assertCount(3, $this->plans->due(new DateTimeImmutable('2027-01-25'), PaymentPlans::MAX_BATCH + 1));
    }

    public function testAPlanPastItsCorrectionPeriodDefaultsAndReleasesTheGoods(): void
    {
        $this->opened('1');
        $this->opened('2', new DateTimeImmutable('2026-12-05 10:00:00'));
        $paid = $this->opened('3');
        $this->pay($paid, 3_334);
        $this->plans->recordPayments($paid, $this->at);

        self::assertSame([], $this->plans->lapse(new DateTimeImmutable('2026-12-08 10:00:00')));
        self::assertSame(['1'], $this->plans->lapse(new DateTimeImmutable('2026-12-08 10:00:01')));

        self::assertSame(PlanStatus::Defaulted, $this->store->find('1')?->status());
        self::assertSame(DeferredSaleState::Cancelled, $this->sales->find('1')?->state());
        self::assertFalse($this->sales->find('1')->isStockCommitted());
        self::assertFalse($this->sales->mayFulfil('1'));
        self::assertContains(PaymentPlanDefaulted::class, $this->events->classes());
        self::assertSame(['2'], $this->plans->lapse(new DateTimeImmutable('2027-01-09'), 0), 'One plan at least, the earliest first.');
        self::assertSame(['3'], $this->plans->lapse(new DateTimeImmutable('2027-01-09'), 1));
        self::assertSame(PlanStatus::Defaulted, $this->store->find('3')?->status());
    }

    public function testTheBatchOfLapsesIsCapped(): void
    {
        $this->opened('1');
        $this->opened('2');

        self::assertSame(['1', '2'], $this->plans->lapse(new DateTimeImmutable('2027-01-01'), PaymentPlans::MAX_BATCH + 1));
    }

    public function testAPlanIsCancelledWithItsDeferredSale(): void
    {
        $this->opened('1');

        $plan = $this->plans->cancel('1', $this->at);

        self::assertSame(PlanStatus::Cancelled, $plan->status());
        self::assertSame(PlanStatus::Cancelled, $this->store->find('1')?->status());
        self::assertSame(DeferredSaleState::Cancelled, $this->sales->find('1')?->state());
        self::assertSame(PaymentPlanCancelled::class, $this->events->classes()[1] ?? null);
        self::assertFalse($this->plans->isFrozen('1'));
    }

    public function testAPlanWhoseSaleIsAlreadyClosedIsStillCancelled(): void
    {
        $this->opened('1');
        $this->sales->cancel('1', $this->at);

        self::assertSame(PlanStatus::Cancelled, $this->plans->cancel('1', $this->at)->status());
    }

    public function testACompletedPlanIsNotCancelled(): void
    {
        $order = $this->opened('1');
        $this->pay($order, 10_000);
        $this->plans->recordPayments($order, $this->at);

        $this->expectException(PaymentPlanRefused::class);

        $this->plans->cancel('1', $this->at);
    }

    public function testAPaymentUnderWayIsNotChargedAgain(): void
    {
        $order = $this->opened('1');
        $later = new DateTimeImmutable('2027-01-01 10:00:00');
        self::assertSame(3_334, $this->plans->amountToCharge($order, $this->at)->minorUnits);

        [$payment] = $this->payments->start($order, 'card', $this->at, Money::of(3_334, Currency::of('CAD')));
        self::assertSame(PaymentState::Processing, $payment->state());

        self::assertTrue($this->plans->amountToCharge($order, $this->at)->isZero());
        self::assertSame(3_333, $this->plans->amountToCharge($order, $later)->minorUnits);
        self::assertSame(6_667, $this->plans->amountDue('1', $later)->minorUnits);

        $payment->apply(PaymentNotification::of('a', (string) $payment->externalReference(), PaymentEvent::Authorized));
        self::assertTrue($this->plans->amountToCharge($order, $this->at)->isZero());

        $payment->apply(PaymentNotification::of('b', (string) $payment->externalReference(), PaymentEvent::Captured));
        $this->plans->recordPayments($order, $this->at);
        self::assertSame(3_333, $this->plans->amountToCharge($order, $later)->minorUnits, 'A payment captured is counted by the plan alone.');

        $this->payments->start($order, 'card', $later, Money::of(6_000, Currency::of('CAD')));
        self::assertTrue($this->plans->amountToCharge($order, $later)->isZero());
    }

    public function testAPlanWithAPaymentUnderWayDoesNotDefaultNorHoldTheOthers(): void
    {
        $order = $this->opened('1');
        $this->opened('2', new DateTimeImmutable('2026-12-02 10:00:00'));
        [$payment] = $this->payments->start($order, 'card', $this->at, Money::of(3_334, Currency::of('CAD')));

        self::assertSame(['2'], $this->plans->lapse(new DateTimeImmutable('2027-01-01'), 1));
        self::assertSame(PlanStatus::Active, $this->store->find('1')?->status());

        $payment->apply(PaymentNotification::of('a', (string) $payment->externalReference(), PaymentEvent::Failed));

        self::assertSame(['1'], $this->plans->lapse(new DateTimeImmutable('2027-01-01'), 1));
    }

    public function testAPlanPaidWhileTheBatchRunsDoesNotDefault(): void
    {
        $this->opened('1');
        $this->opened('2', new DateTimeImmutable('2026-12-02 10:00:00'));
        $store = $this->store;
        $terms = new ConfiguredTerms([]);
        $listener = new readonly class($store) implements EventDispatcherInterface {
            public function __construct(
                private PaymentPlanRepository $store,
            ) {
            }

            #[Override]
            public function dispatch(object $event): object
            {
                $paid = $this->store->find('2');

                if ($event instanceof PaymentPlanDefaulted && '1' === $event->orderNumber && $paid instanceof PaymentPlan) {
                    $paid->recordPaid(Money::of(10_000, Currency::of('CAD')), $event->occurredAt);
                    $this->store->update($paid);
                }

                return $event;
            }
        };
        $plans = new PaymentPlans($store, $terms, $this->sales, $this->payments, $this->commerce, $listener);

        self::assertSame(['1'], $plans->lapse(new DateTimeImmutable('2027-01-01')));
        self::assertSame(PlanStatus::Completed, $store->find('2')?->status());
        self::assertNotSame(DeferredSaleState::Cancelled, $this->sales->find('2')?->state());
    }

    public function testAPlanDueAgainWhileTheBatchRunsKeepsTheLastMomentOfItsCorrection(): void
    {
        $this->opened('1');
        $this->opened('2', new DateTimeImmutable('2026-12-02 10:00:00'));
        $listener = self::createStub(EventDispatcherInterface::class);
        $listener->method('dispatch')->willReturnCallback(function (object $event): object {
            $plan = $this->store->find('2');

            if ($event instanceof PaymentPlanDefaulted && '1' === $event->orderNumber && $plan instanceof PaymentPlan) {
                $refundedAt = new DateTimeImmutable('2026-12-13 10:00:00');
                $plan->recordPaid(Money::of(3_334, Currency::of('CAD')), $refundedAt);
                $plan->recordPaid(Money::of(0, Currency::of('CAD')), $refundedAt);
                $this->store->update($plan);
            }

            return $event;
        });
        $plans = new PaymentPlans($this->store, new ConfiguredTerms([]), $this->sales, $this->payments, $this->commerce, $listener);
        $at = new DateTimeImmutable('2026-12-20 10:00:00');

        self::assertSame(['1'], $plans->lapse($at));
        self::assertEquals($at, $this->store->find('2')?->correctBy());
    }

    private function plansUntil(string $deadline): PaymentPlans
    {
        $terms = new ConfiguredTerms(['t' => ['instalments' => 3, 'interval' => 'P1M', 'currency' => 'CAD', 'minimum' => '0', 'deadline' => $deadline, 'grace_days' => 7]]);

        return new PaymentPlans($this->store, $terms, $this->sales, $this->payments, $this->commerce, $this->events);
    }

    /**
     * @param list<Instalment> $instalments
     *
     * @return list<Money>
     */
    private function amounts(array $instalments): array
    {
        return array_map(static fn (Instalment $instalment): Money => $instalment->amount, $instalments);
    }

    /**
     * The payment is written between the reading of the plan and its default.
     */
    public function testADefaultThatLosesTheRaceIsLeftForTheNextRun(): void
    {
        $this->opened('1');
        $late = $this->store->find('1');
        self::assertNotNull($late);
        $store = self::createStub(PaymentPlanRepository::class);
        $store->method('pastCorrection')->willReturn([$late]);
        $store->method('find')->willReturn($late);
        $store->method('update')->willThrowException(PaymentPlanChanged::since('1'));
        $plans = new PaymentPlans($store, new ConfiguredTerms([]), $this->sales, $this->payments, $this->commerce, $this->events);

        self::assertSame([], $plans->lapse(new DateTimeImmutable('2027-01-01')));
        self::assertNotSame(DeferredSaleState::Cancelled, $this->sales->find('1')?->state());
        self::assertNotContains(PaymentPlanDefaulted::class, $this->events->classes());
    }

    private function opened(string $number, ?DateTimeImmutable $at = null): Order
    {
        $order = Orders::placed($number, 10_000, $at);
        $this->plans->open($order, 'three_months', $at ?? $this->at);

        return $order;
    }

    private function pay(Order $order, int $minorUnits): void
    {
        [$payment] = $this->payments->start($order, 'card', $this->at, Money::of($minorUnits, Currency::of('CAD')));
        $payment->apply(PaymentNotification::of('n'.++$this->notifications, (string) $payment->externalReference(), PaymentEvent::Captured));
    }

    /**
     * @param list<PaymentPlan> $plans
     *
     * @return list<string>
     */
    private function numbers(array $plans): array
    {
        return array_map(static fn (PaymentPlan $plan): string => $plan->orderNumber, $plans);
    }
}
