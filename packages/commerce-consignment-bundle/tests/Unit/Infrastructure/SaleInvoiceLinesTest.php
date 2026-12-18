<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Tests\Unit\Infrastructure;

use Phil\CommerceConsignmentBundle\Domain\Exception\ConsignmentRefused;
use Phil\CommerceConsignmentBundle\Domain\Service\Ledger;
use Phil\CommerceConsignmentBundle\Domain\Stock\IssueOrder;
use Phil\CommerceConsignmentBundle\Domain\ValueObject\ConsignmentTerms;
use Phil\CommerceConsignmentBundle\Infrastructure\Invoicing\SaleInvoiceLines;
use Phil\CommerceConsignmentBundle\Infrastructure\Memory\InMemoryLedgerRepository;
use Phil\CommerceConsignmentBundle\Tests\Unit\Support\Fixtures;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\Money\Currency;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SaleInvoiceLines::class)]
#[CoversClass(ConsignmentTerms::class)]
#[CoversClass(ConsignmentRefused::class)]
final class SaleInvoiceLinesTest extends TestCase
{
    private Ledger $ledger;

    protected function setUp(): void
    {
        $this->ledger = new Ledger(new InMemoryLedgerRepository());
    }

    public function testTwoCopiesOfTwoConsignorsBilledOnTwoDaysKeepTheirOwnConsignorAndTerms(): void
    {
        $this->ledger->receive(Fixtures::consigned(1, 'author-ann', ConsignmentTerms::share(Fixtures::cad(1500)), 'CS-1'), Fixtures::at(9));
        $this->ledger->receive(Fixtures::consigned(1, 'artisan-bo', ConsignmentTerms::commission(300_000), 'CS-2'), Fixtures::at(9, 30));

        $today = $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::cad(2000), IssueOrder::OldestFirst, Fixtures::at(10));
        $tomorrow = $this->ledger->sell('ORD-2', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::cad(2200), IssueOrder::OldestFirst, Fixtures::at(10)->modify('+1 day'));

        self::assertSame([['Game', 1, 2000, [], 'author-ann', 'share 15.00 CAD a unit']], $this->described(SaleInvoiceLines::of($today, 'Game')));
        self::assertSame([['Game', 1, 2200, [], 'artisan-bo', 'commission 300000 ppm']], $this->described(SaleInvoiceLines::of($tomorrow, 'Game')));
    }

    public function testASaleOfSeveralLayersBillsOneLinePerLayerAndTheShopsUnitsForNoOne(): void
    {
        $this->ledger->receive(Fixtures::mixedReceipt(), Fixtures::at(9));
        $sale = $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 7, Fixtures::cad(2000), IssueOrder::OwnedFirst, Fixtures::at(10));
        $gst = TaxRate::ofPercent('GST', '5');

        $lines = SaleInvoiceLines::of($sale, 'Book', [$gst]);

        self::assertSame([['Book', 5, 2000, ['GST'], null, null], ['Book', 2, 2000, ['GST'], Fixtures::AUTHOR, 'share 15.00 CAD a unit']], $this->described($lines));

        $invoice = Invoice::draft('I-1', Customer::of('C-1', 'Ann'), Currency::of('CAD'));

        foreach ($lines as $line) {
            $invoice->addLine($line);
        }

        self::assertSame(14_700, $invoice->total()->minorUnits);
    }

    public function testAReturnIsNotInvoiced(): void
    {
        $this->ledger->receive(Fixtures::mixedReceipt(), Fixtures::at(9));
        $this->ledger->sell('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::cad(2000), IssueOrder::ConsignedFirst, Fixtures::at(10));

        $return = $this->ledger->returnSold('ORD-1', Fixtures::BOOK, Fixtures::SHELF, 1, Fixtures::at(11));

        $this->expectException(ConsignmentRefused::class);
        $this->expectExceptionMessageIs('ORD-1 brings units back: a return is credited, not invoiced.');

        SaleInvoiceLines::of($return, 'Book');
    }

    /**
     * @param list<InvoiceLine> $lines
     *
     * @return list<array{string, int, int, list<string>, string|null, string|null}>
     */
    private function described(array $lines): array
    {
        return array_map(static fn (InvoiceLine $line): array => [
            $line->description,
            $line->quantity,
            $line->unitPrice->minorUnits,
            array_map(static fn (TaxRate $rate): string => $rate->code, $line->taxRates),
            $line->beneficiary?->payee,
            $line->beneficiary?->rule,
        ], $lines);
    }
}
