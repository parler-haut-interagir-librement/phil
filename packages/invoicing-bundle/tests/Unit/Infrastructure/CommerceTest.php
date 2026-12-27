<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Contract\DocumentSeries;
use Phil\CommerceBundle\Application\DocumentRegister;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\ValueObject\DocumentType;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Infrastructure\Commerce\InvoiceDocumentTypes;
use Phil\InvoicingBundle\Infrastructure\Commerce\RegisterInvoiceNumbers;
use Phil\InvoicingBundle\Infrastructure\Memory\InMemoryInvoiceRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvoiceDocumentTypes::class)]
#[CoversClass(RegisterInvoiceNumbers::class)]
final class CommerceTest extends TestCase
{
    public function testTheInvoicesAreASeriesOfTheRegister(): void
    {
        $types = [...new InvoiceDocumentTypes()->documentTypes()];

        self::assertEquals([DocumentType::of('invoice', 'INV-', 8, Visibility::Unlisted)], $types);
        self::assertEquals([DocumentType::of('invoice', 'F-', 5, Visibility::Unlisted)], [...new InvoiceDocumentTypes('F-', 5)->documentTypes()]);
    }

    public function testTheNextNumberIsTakenFromTheRegister(): void
    {
        $series = new class implements DocumentSeries {
            private int $last = 0;

            public function nextIn(DocumentType $type): string
            {
                return $type->format(++$this->last);
            }
        };
        $numbers = new RegisterInvoiceNumbers(new DocumentRegister([new InvoiceDocumentTypes()], $series));

        self::assertSame('INV-00000001', $numbers->next());
        self::assertSame('INV-00000002', $numbers->next());
    }

    /**
     * An earlier phil/commerce-bundle, whose counter is not stored, gives one number over and over: it is returned, and
     * the store refuses it.
     */
    public function testANumberGivenOverAndOverIsNotAskedForEver(): void
    {
        $series = self::createStub(DocumentSeries::class);
        $series->method('nextIn')->willReturn('INV-00000001');
        $invoice = Invoice::draft('I-1', Customer::of('C-1', 'Alice'), Currency::of('CAD'));
        $invoice->addLine(InvoiceLine::of('Work', 1, Money::of(1_000, Currency::of('CAD'))));
        $invoice->issue('INV-00000001', new DateTimeImmutable('2026-12-01'), PaymentTerms::net(30));

        $invoices = new InMemoryInvoiceRepository();
        $invoices->save($invoice);

        self::assertSame('INV-00000001', new RegisterInvoiceNumbers(new DocumentRegister([new InvoiceDocumentTypes()], $series), $invoices)->next());
    }
}
