<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanChanged;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;
use Phil\CommercePaymentPlansBundle\Domain\PlanStatus;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the payment plans does, run against each.
 */
abstract class PaymentPlanRepositoryContract extends TestCase
{
    abstract protected function repository(): PaymentPlanRepository;

    public function testAPlanStoredReadsBackTheSame(): void
    {
        $repository = $this->repository();
        $plan = $this->plan('A-1', '2027-01-31 23:30:00');
        $plan->recordPaid($this->cad(3_334), new DateTimeImmutable('2027-02-01T05:00:00Z'));
        $plan->cancel(new DateTimeImmutable('2027-02-02T00:00:00Z'));

        $repository->add($plan);

        $found = $repository->find('A-1');

        self::assertInstanceOf(PaymentPlan::class, $found);
        self::assertSame('three_months', $found->terms);
        self::assertSame(7, $found->graceDays);
        self::assertSame('America/Toronto', $found->openedAt->getTimezone()->getName());
        self::assertSame('2027-01-31 23:30', $found->openedAt->format('Y-m-d H:i'));
        self::assertSame(3_334, $found->paid()->minorUnits);
        self::assertSame('CAD', $found->paid()->currency->code);
        self::assertSame(PlanStatus::Cancelled, $found->status());
        self::assertSame('2027-02-02T00:00:00+00:00', $found->closedAt()?->setTimezone(new DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(
            [[1, 3_334, '2027-01-31 23:30 America/Toronto'], [2, 3_333, '2027-02-28 23:30 America/Toronto'], [3, 3_333, '2027-03-31 23:30 America/Toronto']],
            array_map(static fn (Instalment $instalment): array => [$instalment->position, $instalment->amount->minorUnits, $instalment->dueAt->format('Y-m-d H:i e')], $found->instalments),
        );
    }

    public function testAnUnknownPlanIsNotFound(): void
    {
        self::assertNull($this->repository()->find('none'));
    }

    public function testAChangedPlanIsStoredAgainWithItsScheduleUnchanged(): void
    {
        $repository = $this->repository();
        $plan = $this->plan('A-1');
        $repository->add($plan);
        $plan->recordPaid($this->cad(3_334), new DateTimeImmutable('2026-12-02'));

        $repository->update($plan);
        $plan->recordPaid($this->cad(10_000), new DateTimeImmutable('2026-12-02'));

        $repository->update($plan);

        $found = $repository->find('A-1');
        self::assertSame(PlanStatus::Completed, $found?->status());
        self::assertSame(10_000, $found->paid()->minorUnits);
        self::assertNotNull($found->closedAt());
        self::assertCount(3, $found->instalments);
    }

    public function testThePlansDueAreTheActiveOnesTheLongestDueFirst(): void
    {
        $repository = $this->repository();
        $repository->add($this->plan('B', '2026-12-03 10:00:00'));
        $repository->add($this->plan('A', '2026-12-03 10:00:00'));
        $repository->add($this->plan('C', '2026-12-01 10:00:00'));

        $later = $this->plan('D', '2026-12-10 10:00:00');
        $repository->add($later);
        $paid = $this->plan('E', '2026-11-02 10:00:00');
        $paid->recordPaid($this->cad(3_334), new DateTimeImmutable('2026-11-01'));

        $repository->add($paid);
        $cancelled = $this->plan('F', '2026-11-01 10:00:00');
        $cancelled->cancel(new DateTimeImmutable('2026-11-02'));

        $repository->add($cancelled);

        self::assertSame(['C', 'E', 'A', 'B'], $this->numbers($repository->due(new DateTimeImmutable('2026-12-05 00:00:00'), 10)));
        self::assertSame(['C', 'E'], $this->numbers($repository->due(new DateTimeImmutable('2026-12-05 00:00:00'), 2)));
        self::assertSame(['C'], $this->numbers($repository->due(new DateTimeImmutable('2026-12-01 10:00:00-05:00'), 10)), 'An instalment due at that very moment is due.');
        self::assertSame([], $repository->due(new DateTimeImmutable('2026-12-01 09:59:59-05:00'), 10));
        self::assertSame([], $repository->due(new DateTimeImmutable('2026-12-05'), 0));
        self::assertSame([], $repository->due(new DateTimeImmutable('2026-12-05'), -1), 'A negative limit gives nothing, not everything.');
    }

    public function testThePlansPastCorrectionAreTheActiveOnesTheEarliestFirst(): void
    {
        $repository = $this->repository();
        $repository->add($this->plan('B', '2026-12-01 10:00:00'));
        $repository->add($this->plan('A', '2026-12-01 10:00:00'));
        $repository->add($this->plan('C', '2026-11-20 10:00:00'));

        $cancelled = $this->plan('D', '2026-11-01 10:00:00');
        $cancelled->cancel(new DateTimeImmutable('2026-11-02'));

        $repository->add($cancelled);
        $completed = $this->plan('E', '2026-11-01 10:00:00');
        $completed->recordPaid($this->cad(10_000), new DateTimeImmutable('2026-11-02'));

        $repository->add($completed);

        self::assertSame(['C'], $this->numbers($repository->pastCorrection(new DateTimeImmutable('2026-12-08 10:00:00 America/Toronto'), 10)), 'The end of a correction period is not past.');
        self::assertSame(['C', 'A', 'B'], $this->numbers($repository->pastCorrection(new DateTimeImmutable('2026-12-08 10:00:01 America/Toronto'), 10)));
        self::assertSame(['C'], $this->numbers($repository->pastCorrection(new DateTimeImmutable('2026-12-09'), 1)));
    }

    protected function plan(string $orderNumber, string $openedAt = '2026-12-01 10:00:00'): PaymentPlan
    {
        $terms = new PlanTerms('three_months', 3, 'P1M', $this->cad(0));

        return PaymentPlan::open($orderNumber, $this->cad(10_000), $terms, new DateTimeImmutable($openedAt, new DateTimeZone('America/Toronto')))[0];
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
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

    public function testAnOldCopyDoesNotOverwriteThePlan(): void
    {
        $repository = $this->repository();
        $repository->add($this->plan('A-1'));

        $first = $repository->find('A-1');
        $second = $repository->find('A-1');
        self::assertNotNull($first);
        self::assertNotNull($second);
        $first->recordPaid($this->cad(10_000), new DateTimeImmutable('2026-12-02'));
        $repository->update($first);
        $second->default(new DateTimeImmutable('2027-01-15'));

        try {
            $repository->update($second);
            self::fail('The copy read before the last payment is refused.');
        } catch (PaymentPlanChanged $paymentPlanChanged) {
            self::assertSame('The plan of the order A-1 changed since it was read: read it again.', $paymentPlanChanged->getMessage());
        }

        self::assertSame(PlanStatus::Completed, $repository->find('A-1')?->status());
    }

    public function testAPlanNeverStoredIsNotUpdated(): void
    {
        $this->expectException(PaymentPlanChanged::class);

        $this->repository()->update($this->plan('A-1'));
    }

    public function testAnOrderHasOnePlan(): void
    {
        $repository = $this->repository();
        $repository->add($this->plan('A-1'));

        $this->expectExceptionObject(PaymentPlanRefused::because('The order A-1 is already paid in instalments.'));

        $repository->add($this->plan('A-1'));
    }

    public function testTheCorrectionPeriodOfAnInstalmentDueAgainIsKept(): void
    {
        $repository = $this->repository();
        $plan = $this->plan('A-1');
        $plan->recordPaid($this->cad(6_667), new DateTimeImmutable('2026-12-01'));

        $repository->add($plan);
        $plan->recordPaid($this->cad(5_667), new DateTimeImmutable('2027-01-20T15:00:00Z'));
        $repository->update($plan);

        $found = $repository->find('A-1');

        self::assertSame('2027-01-20 10:00 America/Toronto', $found?->dueAgainAt()?->format('Y-m-d H:i e'));
        self::assertEquals($plan->correctBy(), $found->correctBy());
        self::assertSame([], $repository->pastCorrection(new DateTimeImmutable('2027-01-27T15:00:00Z'), 10));
        self::assertCount(1, $repository->pastCorrection(new DateTimeImmutable('2027-01-27T15:00:01Z'), 10));
    }

    public function testEachWriteGivesThePlanItsNextVersion(): void
    {
        $repository = $this->repository();
        $plan = $this->plan('A-1');
        $repository->add($plan);
        $repository->add($this->plan('A-2'));
        self::assertSame(1, $repository->find('A-1')?->version());

        $plan->recordPaid($this->cad(3_334), new DateTimeImmutable('2026-12-02'));
        $repository->update($plan);

        self::assertSame(2, $plan->version());
        self::assertSame(2, $repository->find('A-1')?->version());
        self::assertSame(1, $repository->find('A-2')?->version());
        self::assertSame(0, $repository->find('A-2')->paid()->minorUnits);
    }

    public function testAPlanChangedButNotWrittenStaysAsItWasStored(): void
    {
        $repository = $this->repository();
        $plan = $this->plan('A-1');
        $at = new DateTimeImmutable('2026-12-02');
        $repository->add($plan);

        $plan->recordPaid($this->cad(3_334), $at);
        self::assertSame(0, $repository->find('A-1')?->paid()->minorUnits);

        $repository->update($plan);
        $plan->recordPaid($this->cad(6_667), $at);
        self::assertSame(3_334, $repository->find('A-1')?->paid()->minorUnits);

        $repository->due(new DateTimeImmutable('2027-01-15'), 1)[0]->recordPaid($this->cad(10_000), $at);
        self::assertSame(3_334, $repository->find('A-1')->paid()->minorUnits);
    }
}
