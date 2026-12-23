<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\CommercePaymentPlansBundle\Domain\Event\InstalmentDeclined;
use Phil\CommercePaymentPlansBundle\Domain\Event\InstalmentPaid;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanCancelled;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanCompleted;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanDefaulted;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanEvent;
use Phil\CommercePaymentPlansBundle\Domain\Event\PaymentPlanOpened;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;
use Phil\CommercePaymentPlansBundle\Domain\PlanStatus;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\CommercePaymentPlansBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentPlan::class)]
#[CoversClass(PlanStatus::class)]
#[CoversClass(PaymentPlanEvent::class)]
#[CoversClass(PaymentPlanOpened::class)]
#[CoversClass(InstalmentPaid::class)]
#[CoversClass(InstalmentDeclined::class)]
#[CoversClass(PaymentPlanCompleted::class)]
#[CoversClass(PaymentPlanDefaulted::class)]
#[CoversClass(PaymentPlanCancelled::class)]
final class PaymentPlanTest extends TestCase
{
    use AssertsRefusal;

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-01 10:00:00');
    }

    public function testAPlanOpensWithItsScheduleFixed(): void
    {
        [$plan, $events] = $this->open();

        self::assertSame('A-1', $plan->orderNumber);
        self::assertSame('three_months', $plan->terms);
        self::assertSame(7, $plan->graceDays);
        self::assertSame($this->at, $plan->openedAt);
        self::assertCount(3, $plan->instalments);
        self::assertSame(PlanStatus::Active, $plan->status());
        self::assertNull($plan->closedAt());
        self::assertTrue($plan->paid()->isZero());
        self::assertSame(10_000, $plan->total()->minorUnits);
        self::assertSame(10_000, $plan->remaining()->minorUnits);
        self::assertSame(0, $plan->paidInstalments());
        self::assertSame(1, $plan->nextInstalment()?->position);
        self::assertEquals([new PaymentPlanOpened('A-1', $this->at)], $events);
    }

    public function testTheFirstInstalmentIsDueAtOnceAndTheOthersOnTheirDates(): void
    {
        [$plan] = $this->open();

        self::assertSame(3_334, $plan->amountDue($this->at)->minorUnits);
        self::assertSame(3_334, $plan->amountDue(new DateTimeImmutable('2027-01-01 09:59:59'))->minorUnits);
        self::assertSame(6_667, $plan->amountDue(new DateTimeImmutable('2027-01-01 10:00:00'))->minorUnits);
        self::assertSame(10_000, $plan->amountDue(new DateTimeImmutable('2027-03-01'))->minorUnits);
        self::assertSame(0, $plan->amountDue(new DateTimeImmutable('2026-11-30'))->minorUnits);
    }

    public function testAnInstalmentIsPaidOnceThePaymentsCoverIt(): void
    {
        [$plan] = $this->open();

        self::assertSame([], $plan->recordPaid($this->cad(3_333), $this->at));
        self::assertSame(0, $plan->paidInstalments());
        self::assertSame(1, $plan->amountDue($this->at)->minorUnits);

        self::assertEquals([new InstalmentPaid('A-1', $this->at, 1)], $plan->recordPaid($this->cad(3_334), $this->at));
        self::assertSame(1, $plan->paidInstalments());
        self::assertSame(2, $plan->nextInstalment()?->position);
        self::assertSame(0, $plan->amountDue($this->at)->minorUnits);
        self::assertSame(6_666, $plan->remaining()->minorUnits);
        self::assertSame(3_334, $plan->paid()->minorUnits);
    }

    public function testAPaymentLargerThanAskedPaysTheNextInstalmentsEarly(): void
    {
        [$plan] = $this->open();
        $later = new DateTimeImmutable('2026-12-05');

        self::assertEquals(
            [new InstalmentPaid('A-1', $later, 1), new InstalmentPaid('A-1', $later, 2)],
            $plan->recordPaid($this->cad(7_000), $later),
        );
        self::assertSame(PlanStatus::Active, $plan->status());
        self::assertSame(0, $plan->amountDue(new DateTimeImmutable('2027-01-15'))->minorUnits);
        self::assertSame(3_000, $plan->amountDue(new DateTimeImmutable('2027-02-01 10:00:00'))->minorUnits);
    }

    public function testThePlanIsCompletedWithItsLastInstalment(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(6_667), $this->at);
        $paidAt = new DateTimeImmutable('2027-02-01 11:00:00');

        self::assertEquals(
            [new InstalmentPaid('A-1', $paidAt, 3), new PaymentPlanCompleted('A-1', $paidAt)],
            $plan->recordPaid($this->cad(10_000), $paidAt),
        );
        self::assertSame(PlanStatus::Completed, $plan->status());
        self::assertSame($paidAt, $plan->closedAt());
        self::assertNull($plan->nextInstalment());
        self::assertNull($plan->correctBy());
        self::assertTrue($plan->remaining()->isZero());
        self::assertSame([], $plan->recordPaid($this->cad(5_000), $paidAt), 'A closed plan follows nothing more.');
        self::assertSame(10_000, $plan->paid()->minorUnits);
    }

    public function testPayingMoreThanTheTotalCompletesThePlan(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(10_500), $this->at);

        self::assertSame(PlanStatus::Completed, $plan->status());
        self::assertTrue($plan->remaining()->isZero());
        self::assertTrue($plan->amountDue(new DateTimeImmutable('2027-12-01'))->isZero());
    }

    public function testARefundMakesTheInstalmentsItUncoversDueAgain(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(6_667), $this->at);

        self::assertSame([], $plan->recordPaid($this->cad(3_334), $this->at));
        self::assertSame(1, $plan->paidInstalments());
        self::assertSame(3_333, $plan->amountDue(new DateTimeImmutable('2027-01-02'))->minorUnits);
    }

    public function testAnInstalmentDueAgainOpensANewCorrectionPeriod(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(6_667), $this->at);
        self::assertNull($plan->dueAgainAt());

        $refundedAt = new DateTimeImmutable('2027-01-20 10:00:00');
        $plan->recordPaid($this->cad(5_667), $refundedAt);

        self::assertEquals($refundedAt, $plan->dueAgainAt());
        self::assertEquals(new DateTimeImmutable('2027-01-27 10:00:00'), $plan->correctBy());

        try {
            $plan->default(new DateTimeImmutable('2027-01-27 10:00:00'));
            self::fail('The buyer has the whole correction period to pay again.');
        } catch (PaymentPlanRefused) {
        }

        self::assertSame(PlanStatus::Active, $plan->status());
        self::assertCount(1, $plan->default(new DateTimeImmutable('2027-01-27 10:00:01')));
    }

    public function testTheOtherInstalmentsDueAgainKeepTheirCorrectionPeriod(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(6_667), $this->at);
        $plan->recordPaid($this->cad(0), new DateTimeImmutable('2027-01-20 10:00:00'));
        $plan->recordPaid($this->cad(3_334), new DateTimeImmutable('2027-01-22 10:00:00'));

        self::assertEquals(new DateTimeImmutable('2027-01-27 10:00:00'), $plan->correctBy());

        $plan->recordPaid($this->cad(6_667), new DateTimeImmutable('2027-01-23 10:00:00'));

        self::assertEquals(new DateTimeImmutable('2027-02-08 10:00:00'), $plan->correctBy(), 'An instalment due later is counted from its own date.');
    }

    public function testARefundThatUncoversNothingMovesNothing(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(4_000), $this->at);
        $plan->recordPaid($this->cad(3_334), new DateTimeImmutable('2027-01-05 10:00:00'));

        self::assertNull($plan->dueAgainAt());
        self::assertEquals(new DateTimeImmutable('2027-01-08 10:00:00'), $plan->correctBy());
    }

    public function testAnAmountInAnotherCurrencyIsRefused(): void
    {
        [$plan] = $this->open();

        self::assertRefused(fn (): mixed => $plan->recordPaid(Money::of(100, Currency::of('USD')), $this->at), 'The plan of the order A-1 is paid in CAD, not in USD.');
    }

    public function testAnAmountInAnotherCurrencyIsRefusedOnAClosedPlanToo(): void
    {
        [$plan] = $this->open();
        $plan->cancel($this->at);

        $this->expectException(PaymentPlanRefused::class);

        $plan->recordPaid(Money::of(100, Currency::of('USD')), $this->at);
    }

    public function testTheCorrectionPeriodRunsFromTheDueDateOfTheNextInstalment(): void
    {
        [$plan] = $this->open();

        self::assertEquals(new DateTimeImmutable('2026-12-08 10:00:00'), $plan->correctBy());

        $plan->recordPaid($this->cad(3_334), $this->at);

        self::assertEquals(new DateTimeImmutable('2027-01-08 10:00:00'), $plan->correctBy());
    }

    public function testAPlanIsLateWhileAnInstalmentIsDueAndUnpaid(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(3_334), $this->at);

        self::assertFalse($plan->isLate(new DateTimeImmutable('2027-01-01 09:59:59')));
        self::assertTrue($plan->isLate(new DateTimeImmutable('2027-01-01 10:00:00')));
    }

    public function testADeclineTellsTheBuyerUntilWhenToFixIt(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(3_334), $this->at);
        $declinedAt = new DateTimeImmutable('2027-01-03 10:00:00');

        self::assertEquals(
            [new InstalmentDeclined('A-1', $declinedAt, 2, $this->cad(3_333), new DateTimeImmutable('2027-01-08 10:00:00'))],
            $plan->recordDecline($declinedAt),
        );
        self::assertSame(PlanStatus::Active, $plan->status());
        self::assertEquals(new DateTimeImmutable('2027-01-08 10:00:00'), $plan->correctBy(), 'A decline does not move the end of the correction period.');
    }

    public function testAnInstalmentIsDeclinedFromItsDueMoment(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid(self::cad(3_334), $this->at);
        $dueAt = new DateTimeImmutable('2027-01-01 10:00:00');

        [$declined] = $plan->recordDecline($dueAt);

        self::assertInstanceOf(InstalmentDeclined::class, $declined);
        self::assertSame('A-1', $declined->orderNumber);
        self::assertSame($dueAt, $declined->occurredAt);
        self::assertSame(2, $declined->position);
        self::assertSame(3_333, $declined->amountDue->minorUnits);
        self::assertEquals(new DateTimeImmutable('2027-01-08 10:00:00'), $declined->correctBy);
    }

    public function testACompletedPlanIsNotDeclined(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid(self::cad(10_000), $this->at);

        self::assertRefused(static fn (): array => $plan->recordDecline(new DateTimeImmutable('2027-03-01')), 'No instalment of the order A-1 is due to decline.');
    }

    public function testAnInstalmentPaidCarriesItsOrderAndMoment(): void
    {
        [$plan] = $this->open();

        [$paid] = $plan->recordPaid(self::cad(3_334), $this->at);

        self::assertInstanceOf(InstalmentPaid::class, $paid);
        self::assertSame('A-1', $paid->orderNumber);
        self::assertSame($this->at, $paid->occurredAt);
        self::assertSame($this->at, $paid->occurredAt());
        self::assertSame(1, $paid->position);
    }

    public function testNothingDueIsNotDeclined(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(3_334), $this->at);

        self::assertRefused(static fn (): mixed => $plan->recordDecline(new DateTimeImmutable('2026-12-20')), 'No instalment of the order A-1 is due to decline.');
    }

    public function testAClosedPlanIsNotDeclined(): void
    {
        [$plan] = $this->open();
        $plan->cancel($this->at);

        $this->expectException(PaymentPlanRefused::class);

        $plan->recordDecline(new DateTimeImmutable('2027-02-01'));
    }

    public function testAPlanDefaultsOnlyAfterItsCorrectionPeriod(): void
    {
        [$plan] = $this->open();

        try {
            $plan->default(new DateTimeImmutable('2026-12-08 10:00:00'));
            self::fail('The last moment of the correction period still lets the buyer pay.');
        } catch (PaymentPlanRefused $paymentPlanRefused) {
            self::assertSame('The plan of the order A-1 is not past a correction period.', $paymentPlanRefused->getMessage());
        }

        $at = new DateTimeImmutable('2026-12-08 10:00:01');

        self::assertEquals([new PaymentPlanDefaulted('A-1', $at)], $plan->default($at));
        self::assertSame(PlanStatus::Defaulted, $plan->status());
        self::assertSame($at, $plan->closedAt());
        self::assertNull($plan->correctBy());
        self::assertTrue($plan->amountDue($at)->isZero());
        self::assertFalse($plan->isLate($at));
    }

    public function testADefaultedPlanDoesNotDefaultAgain(): void
    {
        [$plan] = $this->open();
        $plan->default(new DateTimeImmutable('2027-01-01'));

        $this->expectException(PaymentPlanRefused::class);

        $plan->default(new DateTimeImmutable('2027-02-01'));
    }

    public function testACompletedPlanDoesNotDefault(): void
    {
        [$plan] = $this->open();
        $plan->recordPaid($this->cad(10_000), $this->at);

        $this->expectException(PaymentPlanRefused::class);

        $plan->default(new DateTimeImmutable('2028-01-01'));
    }

    public function testAPlanIsCancelledOnce(): void
    {
        [$plan] = $this->open();

        self::assertEquals([new PaymentPlanCancelled('A-1', $this->at)], $plan->cancel($this->at));
        self::assertSame(PlanStatus::Cancelled, $plan->status());
        self::assertSame($this->at, $plan->closedAt());
        self::assertNull($plan->correctBy());
        self::assertSame(1, $plan->nextInstalment()?->position);

        self::assertRefused(fn (): mixed => $plan->cancel($this->at), 'The plan of the order A-1 is cancelled: it is not cancelled.');
    }

    public function testAStoredPlanIsRestoredAsItWas(): void
    {
        $instalments = [
            new Instalment(1, $this->cad(500), $this->at),
            new Instalment(2, $this->cad(500), $this->at->modify('+1 month')),
        ];
        $closedAt = new DateTimeImmutable('2027-01-02');
        $plan = PaymentPlan::restore('B-2', 'two', $instalments, 3, $this->at, $this->cad(1_000), PlanStatus::Completed, $closedAt, new DateTimeImmutable('2026-12-20'), 4);

        self::assertSame('B-2', $plan->orderNumber);
        self::assertSame('two', $plan->terms);
        self::assertSame($instalments, $plan->instalments);
        self::assertSame(3, $plan->graceDays);
        self::assertSame($this->at, $plan->openedAt);
        self::assertSame(1_000, $plan->paid()->minorUnits);
        self::assertSame(PlanStatus::Completed, $plan->status());
        self::assertSame($closedAt, $plan->closedAt());
        self::assertEquals(new DateTimeImmutable('2026-12-20'), $plan->dueAgainAt());
        self::assertSame(4, $plan->version());
        self::assertSame(1, PaymentPlan::restore('B-2', 'two', $instalments, 3, $this->at, $this->cad(0), PlanStatus::Active, null)->version());
        self::assertSame(1, $this->open()[0]->version());
    }

    public function testOnlyAnActivePlanIsOpen(): void
    {
        self::assertFalse(PlanStatus::Active->isClosed());
        self::assertTrue(PlanStatus::Completed->isClosed());
        self::assertTrue(PlanStatus::Defaulted->isClosed());
        self::assertTrue(PlanStatus::Cancelled->isClosed());
    }

    /**
     * @return array{PaymentPlan, list<PaymentPlanEvent>}
     */
    private function open(): array
    {
        return PaymentPlan::open('A-1', $this->cad(10_000), new PlanTerms('three_months', 3, 'P1M', $this->cad(5_000)), $this->at);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
