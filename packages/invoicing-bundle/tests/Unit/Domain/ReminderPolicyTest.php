<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\ReminderPolicy;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReminderPolicy::class)]
final class ReminderPolicyTest extends TestCase
{
    public function testEachStepIsDueOnceItsDayIsReached(): void
    {
        $policy = ReminderPolicy::of();
        $invoice = $this->invoiceDueOn('2026-12-31');

        self::assertSame([1, 7, 30], $policy->days);
        self::assertNull($policy->stepDue($invoice, new DateTimeImmutable('2026-12-31')));
        self::assertSame(1, $policy->stepDue($invoice, new DateTimeImmutable('2027-01-01')));

        $invoice->recordReminder(new DateTimeImmutable('2027-01-01'));
        self::assertNull($policy->stepDue($invoice, new DateTimeImmutable('2027-01-06')));
        self::assertSame(2, $policy->stepDue($invoice, new DateTimeImmutable('2027-01-07')));

        $invoice->recordReminder(new DateTimeImmutable('2027-01-07'));
        self::assertNull($policy->stepDue($invoice, new DateTimeImmutable('2027-01-29')));
        self::assertSame(3, $policy->stepDue($invoice, new DateTimeImmutable('2027-01-30')));

        $invoice->recordReminder(new DateTimeImmutable('2027-01-30'));
        self::assertNull($policy->stepDue($invoice, new DateTimeImmutable('2027-06-30')), 'Never after the last step.');
    }

    public function testAMissedStepIsCaughtUpOnceAndNeverTwiceADay(): void
    {
        $policy = ReminderPolicy::of();
        $invoice = $this->invoiceDueOn('2026-12-31');

        self::assertSame(1, $policy->stepDue($invoice, new DateTimeImmutable('2027-02-15')));

        $invoice->recordReminder(new DateTimeImmutable('2027-02-15'));
        self::assertNull($policy->stepDue($invoice, new DateTimeImmutable('2027-02-15 23:00')));
        self::assertSame(2, $policy->stepDue($invoice, new DateTimeImmutable('2027-02-16')));
    }

    public function testTheLimitsOfTheDays(): void
    {
        self::assertSame([1, 365], ReminderPolicy::of([1, 365])->days);
        self::assertSame([], ReminderPolicy::of([])->days);
        self::assertNull(ReminderPolicy::of([])->stepDue($this->invoiceDueOn('2026-12-31'), new DateTimeImmutable('2027-12-31')));
    }

    /**
     * @param list<int> $days
     */
    #[TestWith([[0]])]
    #[TestWith([[366]])]
    #[TestWith([[7, 7]])]
    #[TestWith([[7, 1]])]
    public function testDaysAreRefused(array $days): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('The reminder days are 1 to 365, each above the one before.');

        ReminderPolicy::of($days);
    }

    private function invoiceDueOn(string $day): Invoice
    {
        $invoice = Invoice::draft('I-1', Customer::of('C-1', 'Ann'), Currency::of('CAD'));
        $invoice->addLine(InvoiceLine::of('Thing', 1, Money::of(1_000, Currency::of('CAD'))));
        $invoice->issue('INV-1', new DateTimeImmutable($day), PaymentTerms::net(0));

        return $invoice;
    }
}
