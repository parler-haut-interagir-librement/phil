<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every store of invoices does.
 */
abstract class InvoiceRepositoryContract extends TestCase
{
    abstract protected function repository(): InvoiceRepository;

    public function testAnInvoiceIsFoundAsItWasSaved(): void
    {
        $repository = $this->repository();
        $invoice = $this->invoice('I-1', 'C-1', 'INV-1', '2026-12-01');
        $repository->save($invoice);

        self::assertEquals($invoice, $repository->find('I-1'));
        self::assertEquals($invoice, $repository->findByNumber('INV-1'));
        self::assertNull($repository->find('I-2'));
        self::assertNull($repository->findByNumber('INV-2'));
    }

    public function testASaveReplacesTheInvoiceOfTheSameIdentifier(): void
    {
        $repository = $this->repository();
        $invoice = $this->invoice('I-1', 'C-1', null, null);
        $repository->save($invoice);
        $invoice->issue('INV-1', new DateTimeImmutable('2026-12-01'), PaymentTerms::net(30));
        $repository->save($invoice);
        $repository->save($invoice);

        self::assertSame(InvoiceStatus::Open, $repository->find('I-1')?->status());
        self::assertCount(1, $repository->ofCustomer('C-1'));
    }

    public function testAChangeReachesTheStoreOnlyOnceSaved(): void
    {
        $repository = $this->repository();
        $repository->save($this->invoice('I-1', 'C-1', null, null));
        $repository->find('I-1')?->void('Typed twice');

        self::assertSame(InvoiceStatus::Draft, $repository->find('I-1')?->status());
    }

    public function testTheInvoicesOfACustomerByIdentifier(): void
    {
        $repository = $this->repository();
        $repository->save($this->invoice('I-3', 'C-1', null, null));
        $repository->save($this->invoice('I-1', 'C-1', null, null));
        $repository->save($this->invoice('I-2', 'C-2', null, null));

        self::assertSame(['I-1', 'I-3'], array_map(static fn (Invoice $invoice): string => $invoice->id, $repository->ofCustomer('C-1')));
        self::assertSame([], $repository->ofCustomer('C-3'));
    }

    public function testTheOverdueOpenInvoicesTheOldestDueFirst(): void
    {
        $repository = $this->repository();
        $repository->save($this->invoice('I-1', 'C-1', 'INV-1', '2026-11-15'));
        $repository->save($this->invoice('I-2', 'C-1', 'INV-2', '2026-11-01'));
        $repository->save($this->invoice('I-0', 'C-1', 'INV-0', '2026-11-15'));
        $repository->save($this->invoice('I-3', 'C-1', 'INV-3', '2026-12-01'));
        $repository->save($this->invoice('I-4', 'C-1', null, null));

        $paid = $this->invoice('I-5', 'C-1', 'INV-5', '2026-10-01');
        $paid->recordPayment(Payment::of('p1', $paid->balance(), new DateTimeImmutable('2026-10-02'), 'card'));

        $repository->save($paid);

        // Issued with net 30: due on 2026-12-01, 2026-12-15 and 2026-12-31.
        $ids = static fn (array $invoices): array => array_map(static fn (Invoice $invoice): string => $invoice->id, $invoices);
        self::assertSame(['I-2', 'I-0', 'I-1'], $ids($repository->overdue(new DateTimeImmutable('2026-12-31'), 10)));
        self::assertSame(['I-2'], $ids($repository->overdue(new DateTimeImmutable('2026-12-15'), 10)), 'Due on the day is not overdue.');
        self::assertSame(['I-2', 'I-0'], $ids($repository->overdue(new DateTimeImmutable('2027-06-01'), 2)));
    }

    public function testAnInvoiceIsFoundForAChange(): void
    {
        $repository = $this->repository();
        $invoice = $this->invoice('I-1', 'C-1', 'INV-1', '2026-12-01');
        $repository->save($invoice);
        $repository->save($this->invoice('I-2', 'C-1', null, null));

        self::assertEquals($invoice, $repository->findForChange('I-1'));
        self::assertNull($repository->findForChange('I-3'));
    }

    public function testThePageOfTheOverdueAfterAnInvoice(): void
    {
        $repository = $this->repository();
        $repository->save($this->invoice('7', 'C-1', 'INV-7', '2026-11-02'));
        $repository->save($this->invoice('9', 'C-1', 'INV-9', '2026-11-01'));
        $repository->save($this->invoice('10', 'C-1', 'INV-10', '2026-11-01'));
        $repository->save($this->invoice('80', 'C-1', 'INV-80', '2026-10-01'));

        $on = new DateTimeImmutable('2027-01-01');
        $read = [];
        $after = null;

        while ([] !== $page = $repository->overdue($on, 1, $after)) {
            $after = $page[0];
            $read[] = $after->id;
        }

        self::assertSame(['80', '10', '9', '7'], $read, 'By due date, then by identifier as text.');
        self::assertSame(['80', '10', '9', '7'], array_map(static fn (Invoice $invoice): string => $invoice->id, $repository->overdue($on, 10)));
        self::assertSame([], $repository->overdue(new DateTimeImmutable('2026-12-01'), 10, $after));
    }

    public function testARemovedInvoiceIsGoneAndTheOthersStay(): void
    {
        $repository = $this->repository();
        $repository->save($this->invoice('I-1', 'C-1', null, null));
        $repository->save($this->invoice('I-2', 'C-1', null, null));
        $repository->remove('I-1');
        $repository->remove('I-3');

        self::assertNull($repository->find('I-1'));
        self::assertNotNull($repository->find('I-2'));
    }

    protected function invoice(string $id, string $customer, ?string $number, ?string $issuedOn): Invoice
    {
        $invoice = Invoice::draft($id, Customer::of($customer, 'Ann', 'ann@example.org', ['1 Main Street']), Currency::of('CAD'));
        $invoice->addLine(InvoiceLine::of('Consulting', 2, Money::of(5_000, Currency::of('CAD'))));

        if (null !== $number && null !== $issuedOn) {
            $invoice->issue($number, new DateTimeImmutable($issuedOn), PaymentTerms::net(30));
        }

        return $invoice;
    }
}
