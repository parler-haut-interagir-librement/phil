<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Invoice::class)]
final class InvoiceTest extends TestCase
{
    public function testADraftChangesFreely(): void
    {
        $invoice = $this->draft();

        self::assertSame('I-1', $invoice->id);
        self::assertSame('C-1', $invoice->customer->reference);
        self::assertSame('CAD', $invoice->currency->code);
        self::assertSame(InvoiceStatus::Draft, $invoice->status());
        self::assertNull($invoice->number());
        self::assertNull($invoice->issuedOn());
        self::assertNull($invoice->terms());
        self::assertNull($invoice->dueOn());
        self::assertNull($invoice->discountUntil());
        self::assertSame(0, $invoice->total()->minorUnits);
        self::assertSame(0, $invoice->daysOverdue(new DateTimeImmutable('2030-01-01')));

        $invoice->addLine($this->line('A', 10_000));
        $invoice->addLine($this->line('B', 2_000));
        $invoice->addLine($this->line('C', 500));
        $invoice->removeLine(1);

        self::assertSame(['A', 'C'], array_map(static fn (InvoiceLine $line): string => $line->description, $invoice->lines()));
        self::assertSame(10_500, $invoice->subtotal()->minorUnits);
        self::assertSame(['GST' => 525, 'QST' => 1_048], array_map(static fn (Money $tax): int => $tax->minorUnits, $invoice->taxes()), 'Each line rounded on its own: 9.975 and 0.49875.');
        self::assertSame(12_073, $invoice->total()->minorUnits);
        self::assertSame(12_073, $invoice->balance()->minorUnits);
    }

    public function testTheTaxesAreSummedByCodeInTheOrderTheyFirstAppear(): void
    {
        $invoice = $this->draft();
        $cad = Currency::of('CAD');
        $invoice->addLine(InvoiceLine::of('Book', 1, Money::of(1_000, $cad), [TaxRate::ofPercent('GST', '5')]));
        $invoice->addLine(InvoiceLine::of('Game', 1, Money::of(1_000, $cad), [TaxRate::ofPercent('QST', '9.975'), TaxRate::ofPercent('GST', '5')]));

        self::assertSame(['GST' => 100, 'QST' => 100], array_map(static fn (Money $tax): int => $tax->minorUnits, $invoice->taxes()));
    }

    public function testRemovingTheFirstOrTheLastLine(): void
    {
        $invoice = $this->draft();
        $invoice->addLine($this->line('A', 1));
        $invoice->addLine($this->line('B', 1));
        $invoice->addLine($this->line('C', 1));
        $invoice->removeLine(0);
        $invoice->removeLine(1);

        self::assertSame(['B'], array_map(static fn (InvoiceLine $line): string => $line->description, $invoice->lines()));
        self::assertSame([0], array_keys($invoice->lines()));
    }

    public function testALineOutsideTheDraftIsRefused(): void
    {
        $invoice = $this->draft();

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('The invoice has no line 0.');

        $invoice->removeLine(0);
    }

    public function testALineInAnotherCurrencyIsRefused(): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('The invoice is in CAD: a line in USD does not go on it.');

        $this->draft()->addLine(InvoiceLine::of('Thing', 1, Money::of(1, Currency::of('USD'))));
    }

    public function testAnInvoiceHoldsUpTo500Lines(): void
    {
        $invoice = $this->draft();

        for ($i = 0; $i < Invoice::MAX_LINES; ++$i) {
            $invoice->addLine($this->line('Line', 1));
        }

        self::assertCount(500, $invoice->lines());

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('An invoice holds up to 500 lines.');

        $invoice->addLine($this->line('Line', 1));
    }

    public function testIssuing(): void
    {
        $invoice = $this->issued(PaymentTerms::of(30, '2', 10));

        self::assertSame(InvoiceStatus::Open, $invoice->status());
        self::assertSame('INV-00000001', $invoice->number());
        self::assertSame('2026-12-01T00:00:00+00:00', $invoice->issuedOn()?->format(\DATE_ATOM));
        self::assertSame('2026-12-31', $invoice->dueOn()?->format('Y-m-d'));
        self::assertSame('2026-12-11', $invoice->discountUntil()?->format('Y-m-d'));
        self::assertSame(30, $invoice->terms()?->netDays);
    }

    public function testADraftIsIssuedOnce(): void
    {
        $invoice = $this->issued();

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('Only a draft is issued.');

        $invoice->issue('INV-2', new DateTimeImmutable(), PaymentTerms::net(30));
    }

    public function testAnIssuedInvoiceTakesNoLine(): void
    {
        $invoice = $this->issued();

        try {
            $invoice->addLine($this->line('More', 1));
            self::fail('A line was added to an issued invoice.');
        } catch (InvalidInvoice $invalidInvoice) {
            self::assertSame('Lines are added to a draft only.', $invalidInvoice->getMessage());
        }

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('Lines are removed from a draft only.');

        $invoice->removeLine(0);
    }

    public function testAnEmptyDraftIsNotIssued(): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('An invoice is issued with one line or more.');

        $this->draft()->issue('INV-1', new DateTimeImmutable(), PaymentTerms::net(30));
    }

    public function testADraftAtZeroIsNotIssued(): void
    {
        $invoice = $this->draft();
        $invoice->addLine($this->line('Thing', 1_000));
        $invoice->addLine(InvoiceLine::of('Discount', 1, Money::of(-1_000, Currency::of('CAD')), [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')]));

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('An invoice is issued for an amount above zero.');

        $invoice->issue('INV-1', new DateTimeImmutable(), PaymentTerms::net(30));
    }

    public function testTheLimitsOfANumber(): void
    {
        $invoice = $this->draft();
        $invoice->addLine($this->line('Thing', 1));
        $invoice->issue(str_repeat('9', 32), new DateTimeImmutable(), PaymentTerms::net(30));
        self::assertSame(32, \strlen((string) $invoice->number()));

        foreach (['', str_repeat('9', 33), 'INV 1', "INV-1\n"] as $number) {
            $other = $this->draft();
            $other->addLine($this->line('Thing', 1));

            try {
                $other->issue($number, new DateTimeImmutable(), PaymentTerms::net(30));
                self::fail(\sprintf('The number "%s" was taken.', $number));
            } catch (InvalidInvoice $exception) {
                self::assertSame('An invoice number is 1 to 32 visible ASCII characters.', $exception->getMessage());
            }
        }
    }

    public function testPartialPaymentsThenTheLastOneSettles(): void
    {
        $invoice = $this->issued();
        $invoice->recordPayment($this->payment('p1', 2_000, '2026-12-05'));

        self::assertSame(InvoiceStatus::Open, $invoice->status());
        self::assertSame(2_000, $invoice->paid()->minorUnits);
        self::assertSame(9_498, $invoice->balance()->minorUnits);

        $invoice->recordPayment($this->payment('p2', 9_498, '2026-12-20'));

        self::assertSame(InvoiceStatus::Paid, $invoice->status());
        self::assertSame(0, $invoice->balance()->minorUnits);
        self::assertSame(['p1', 'p2'], array_map(static fn (Payment $payment): string => $payment->reference, $invoice->payments()));
        self::assertNull($invoice->discountTaken());
    }

    public function testAPaymentAboveTheBalanceIsRefused(): void
    {
        $invoice = $this->issued();

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('The payment of 114.99 is above the balance of 114.98.');

        $invoice->recordPayment($this->payment('p1', 11_499, '2026-12-05'));
    }

    public function testAPaymentIsRecordedOnce(): void
    {
        $invoice = $this->issued();
        $invoice->recordPayment($this->payment('p1', 100, '2026-12-05'));

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('The payment "p1" is already recorded on the invoice.');

        $invoice->recordPayment($this->payment('p1', 100, '2026-12-05'));
    }

    public function testAPaymentInAnotherCurrencyIsRefused(): void
    {
        $invoice = $this->issued();

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('The invoice is in CAD: a payment in USD does not settle it.');

        $invoice->recordPayment(Payment::of('p1', Money::of(1, Currency::of('USD')), new DateTimeImmutable(), 'card'));
    }

    public function testAnInvoiceTakesUpTo500Payments(): void
    {
        $invoice = $this->draft();
        $invoice->addLine($this->line('Thing', 1_000));
        $invoice->issue('INV-1', new DateTimeImmutable('2026-12-01'), PaymentTerms::net(30));

        for ($i = 0; $i < Invoice::MAX_PAYMENTS; ++$i) {
            $invoice->recordPayment($this->payment('p'.$i, 1, '2026-12-02'));
        }

        self::assertCount(500, $invoice->payments());

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('An invoice takes up to 500 payments.');

        $invoice->recordPayment($this->payment('p500', 1, '2026-12-02'));
    }

    public function testADraftOrAPaidInvoiceTakesNoPayment(): void
    {
        try {
            $this->draft()->recordPayment($this->payment('p1', 1, '2026-12-02'));
            self::fail('A draft took a payment.');
        } catch (InvalidInvoice $invalidInvoice) {
            self::assertSame('Payments are recorded on an open invoice only.', $invalidInvoice->getMessage());
        }

        $invoice = $this->issued();
        $invoice->recordPayment($this->payment('p1', 11_498, '2026-12-02'));

        $this->expectException(InvalidInvoice::class);
        $invoice->recordPayment($this->payment('p2', 1, '2026-12-02'));
    }

    public function testTheBalanceLessTheDiscountSettlesWithinItsPeriod(): void
    {
        $invoice = $this->issued(PaymentTerms::of(30, '2', 10));

        self::assertSame(230, $invoice->balance()->subtract($invoice->amountToSettleOn(new DateTimeImmutable('2026-12-11 23:00')))->minorUnits);
        self::assertSame(11_498, $invoice->amountToSettleOn(new DateTimeImmutable('2026-12-12'))->minorUnits);

        $invoice->recordPayment($this->payment('p1', 11_268, '2026-12-11'));

        self::assertSame(InvoiceStatus::Paid, $invoice->status());
        self::assertSame(230, $invoice->discountTaken()?->minorUnits);
        self::assertSame(0, $invoice->balance()->minorUnits);
    }

    public function testTheDiscountIsLostAfterItsPeriod(): void
    {
        $invoice = $this->issued(PaymentTerms::of(30, '2', 10));
        $invoice->recordPayment($this->payment('p1', 11_268, '2026-12-12'));

        self::assertSame(InvoiceStatus::Open, $invoice->status());
        self::assertNull($invoice->discountTaken());
        self::assertSame(230, $invoice->balance()->minorUnits);
    }

    public function testAPartialPaymentWithinThePeriodLeavesTheDiscountForTheRest(): void
    {
        $invoice = $this->issued(PaymentTerms::of(30, '2', 10));
        $invoice->recordPayment($this->payment('p1', 5_000, '2026-12-03'));
        $invoice->recordPayment($this->payment('p2', 6_268, '2026-12-10'));

        self::assertSame(InvoiceStatus::Paid, $invoice->status());
        self::assertSame(230, $invoice->discountTaken()?->minorUnits);
    }

    public function testVoidingADraftOrAnOpenInvoice(): void
    {
        $draft = $this->draft();
        $draft->void(' Typed twice ');
        self::assertSame(InvoiceStatus::Void, $draft->status());
        self::assertSame('Typed twice', $draft->voidReason());

        $open = $this->issued();
        $open->void('Wrong customer');
        self::assertSame(InvoiceStatus::Void, $open->status());
        self::assertSame('INV-00000001', $open->number(), 'The number stays used.');

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('A paid or void invoice is never voided.');

        $open->void('Again');
    }

    public function testAnInvoiceSomethingWasPaidOnIsNotVoided(): void
    {
        $invoice = $this->issued();
        $invoice->recordPayment($this->payment('p1', 100, '2026-12-02'));

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('An invoice something was paid on is never voided: its payments are refunded first.');

        $invoice->void('Wrong customer');
    }

    public function testAVoidNeedsAReason(): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('The reason of a void holds 1 to 500 characters, without control characters.');

        $this->issued()->void(' ');
    }

    public function testReminders(): void
    {
        $invoice = $this->issued();
        $invoice->recordReminder(new DateTimeImmutable('2027-01-02 15:00'));

        self::assertSame(['2027-01-02'], array_map(static fn (DateTimeImmutable $day): string => $day->format('Y-m-d'), $invoice->reminders()));
        self::assertSame('00:00', $invoice->reminders()[0]->format('H:i'));

        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('Only an open invoice is reminded of.');

        $this->draft()->recordReminder(new DateTimeImmutable());
    }

    public function testDaysOverdue(): void
    {
        $invoice = $this->issued();

        self::assertSame(0, $invoice->daysOverdue(new DateTimeImmutable('2026-12-31 23:00')));
        self::assertSame(1, $invoice->daysOverdue(new DateTimeImmutable('2027-01-01')));
        self::assertSame(0, $invoice->daysOverdue(new DateTimeImmutable('2026-12-02')));

        $invoice->recordPayment($this->payment('p1', 11_498, '2027-01-05'));
        self::assertSame(0, $invoice->daysOverdue(new DateTimeImmutable('2027-02-01')), 'A paid invoice is never overdue.');
    }

    public function testRestoringEachState(): void
    {
        $cad = Currency::of('CAD');
        $customer = Customer::of('C-1', 'Ann');
        $lines = [$this->line('Consulting', 10_000)];
        $terms = PaymentTerms::of(30, '2', 10);
        $issued = new DateTimeImmutable('2026-12-01');

        $draft = Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Draft, $lines);
        self::assertSame(InvoiceStatus::Draft, $draft->status());
        self::assertCount(1, $draft->lines());

        $paid = Invoice::restore('I-2', $customer, $cad, InvoiceStatus::Paid, $lines, 'INV-2', $issued, $terms, [$this->payment('p1', 11_268, '2026-12-30')], Money::of(230, $cad), [new DateTimeImmutable('2026-12-29')]);
        self::assertSame(InvoiceStatus::Paid, $paid->status(), 'The discount read back is the one taken, whatever the day of the payment.');
        self::assertSame(230, $paid->discountTaken()?->minorUnits);
        self::assertCount(1, $paid->reminders());

        $void = Invoice::restore('I-3', $customer, $cad, InvoiceStatus::Void, $lines, 'INV-3', $issued, $terms, voidReason: 'Wrong');
        self::assertSame('Wrong', $void->voidReason());
    }

    public function testARestoredInvoiceIsCheckedAgain(): void
    {
        $cad = Currency::of('CAD');
        $customer = Customer::of('C-1', 'Ann');
        $lines = [$this->line('Consulting', 10_000)];
        $issued = new DateTimeImmutable('2026-12-01');
        $terms = PaymentTerms::net(30);
        $cases = [
            'A stored invoice of another status' => [static fn (): Invoice => Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Open, $lines), 'An invoice stored as open reads back as draft.'],
            'An issue without a date' => [static fn (): Invoice => Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Open, $lines, 'INV-1', null, $terms), 'An issued invoice has its date.'],
            'An issue without terms' => [static fn (): Invoice => Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Open, $lines, 'INV-1', $issued), 'An issued invoice has its terms.'],
            'A draft with a date alone' => [static fn (): Invoice => Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Draft, $lines, null, $issued), 'An issued invoice has its terms.'],
            'A draft with terms alone' => [static fn (): Invoice => Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Draft, $lines, null, null, $terms), 'An issued invoice has its date.'],
            'An issue without a number' => [static fn (): Invoice => Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Open, $lines, null, $issued, $terms), 'An invoice number is 1 to 32 visible ASCII characters.'],
            'A discount no payment took' => [fn (): Invoice => Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Open, $lines, 'INV-1', $issued, $terms, [$this->payment('p1', 100, '2026-12-02')], Money::of(5, $cad)), 'A discount is taken by the payment that settles the invoice within its period.'],
            'A discount without a payment' => [static fn (): Invoice => Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Open, $lines, 'INV-1', $issued, $terms, [], Money::of(5, $cad)), 'A discount is taken by the payment that settles the invoice within its period.'],
        ];

        foreach ($cases as $case => [$restore, $message]) {
            try {
                $restore();
                self::fail($case.' was read back.');
            } catch (InvalidInvoice $exception) {
                self::assertSame($message, $exception->getMessage(), $case);
            }
        }

        self::assertSame(InvoiceStatus::Open, Invoice::restore('I-1', $customer, $cad, InvoiceStatus::Open, $lines, 'INV-1', $issued, $terms, [], Money::zero($cad))->status(), 'A discount of zero is none.');
    }

    public function testAnIdentifierIsRefused(): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->expectExceptionMessageIs('An invoice identifier is 1 to 64 visible ASCII characters.');

        Invoice::draft('', Customer::of('C-1', 'Ann'), Currency::of('CAD'));
    }

    public function testASettledInvoiceForgetsItsEmailAddressAtOnce(): void
    {
        $paid = $this->issuedWithAnEmail();
        $paid->recordPayment($this->payment('p1', 11_498, '2026-12-02'));

        $void = $this->issuedWithAnEmail();
        $void->void('Typed twice');

        $draft = Invoice::draft('I-1', Customer::of('C-1', 'Ann', 'ann@example.org'), Currency::of('CAD'));

        foreach ([$paid, $void, $draft] as $invoice) {
            self::assertSame('ann@example.org', $invoice->customer->email);
            $invoice->forgetEmail();
            self::assertSame('Ann', $invoice->customer->name);
            self::assertNull($invoice->customer->email);
            self::assertFalse($invoice->forgetsEmailOnceSettled());
        }
    }

    public function testAnInvoiceOwedForgetsItsEmailAddressOncePaid(): void
    {
        $invoice = $this->issuedWithAnEmail();
        $invoice->forgetEmail();
        $invoice->recordPayment($this->payment('p1', 1_000, '2026-12-02'));

        self::assertTrue($invoice->forgetsEmailOnceSettled());
        self::assertSame('ann@example.org', $invoice->customer->email, 'Its reminders still go out.');

        $invoice->recordPayment($this->payment('p2', 10_498, '2026-12-02'));

        self::assertFalse($invoice->forgetsEmailOnceSettled());
        self::assertEquals(Customer::of('C-1', 'Ann', null, ['1 Main Street']), $invoice->customer);
    }

    public function testAnInvoiceOwedForgetsItsEmailAddressOnceVoid(): void
    {
        $invoice = $this->issuedWithAnEmail();
        $invoice->forgetEmail();
        $invoice->void('Typed twice');

        self::assertNull($invoice->customer->email);
        self::assertFalse($invoice->forgetsEmailOnceSettled());
    }

    public function testARestoredInvoiceForgetsItsEmailAddressOnceSettledWhenItWasAsked(): void
    {
        $issued = $this->issuedWithAnEmail();
        $stored = [$issued->id, $issued->customer, $issued->currency, InvoiceStatus::Open, $issued->lines(), 'INV-00000001', $issued->issuedOn(), $issued->terms()];

        self::assertFalse(Invoice::restore(...$stored)->forgetsEmailOnceSettled());

        $asked = Invoice::restore(...$stored, forgetsEmailOnceSettled: true);
        self::assertTrue($asked->forgetsEmailOnceSettled());
        self::assertSame('ann@example.org', $asked->customer->email);
    }

    public function testWithoutAnErasureTheEmailAddressStays(): void
    {
        $invoice = $this->issuedWithAnEmail();
        $invoice->recordPayment($this->payment('p1', 11_498, '2026-12-02'));

        self::assertSame('ann@example.org', $invoice->customer->email);
    }

    public function testAnInvoiceWithoutAnEmailAddressHasNoneToForget(): void
    {
        $invoice = $this->issued();
        $invoice->forgetEmail();

        self::assertFalse($invoice->forgetsEmailOnceSettled());
    }

    private function issuedWithAnEmail(): Invoice
    {
        $invoice = Invoice::draft('I-1', Customer::of('C-1', 'Ann', 'ann@example.org', ['1 Main Street']), Currency::of('CAD'));
        $invoice->addLine($this->line('Consulting', 10_000));
        $invoice->issue('INV-00000001', new DateTimeImmutable('2026-12-01'), PaymentTerms::net(30));

        return $invoice;
    }

    private function draft(): Invoice
    {
        return Invoice::draft('I-1', Customer::of('C-1', 'Ann'), Currency::of('CAD'));
    }

    /**
     * An invoice of 100.00 plus GST and QST, 114.98 in all, issued on 2026-12-01.
     */
    private function issued(?PaymentTerms $terms = null): Invoice
    {
        $invoice = $this->draft();
        $invoice->addLine($this->line('Consulting', 10_000));
        $invoice->issue('INV-00000001', new DateTimeImmutable('2026-12-01 18:00', new DateTimeZone('America/Toronto')), $terms ?? PaymentTerms::net(30));

        return $invoice;
    }

    private function line(string $description, int $cents): InvoiceLine
    {
        return InvoiceLine::of($description, 1, Money::of($cents, Currency::of('CAD')), [TaxRate::ofPercent('GST', '5'), TaxRate::ofPercent('QST', '9.975')]);
    }

    private function payment(string $reference, int $cents, string $day): Payment
    {
        return Payment::of($reference, Money::of($cents, Currency::of('CAD')), new DateTimeImmutable($day), 'card');
    }
}
