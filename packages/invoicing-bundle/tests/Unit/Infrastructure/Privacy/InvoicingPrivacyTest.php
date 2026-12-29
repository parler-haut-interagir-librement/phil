<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Override;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Domain\ValueObject\Beneficiary;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\ReminderPolicy;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\InvoicingBundle\Infrastructure\Doctrine\InvoicingTables;
use Phil\InvoicingBundle\Infrastructure\Memory\SequentialInvoiceNumbers;
use Phil\InvoicingBundle\Infrastructure\Privacy\InvoicingPrivacy;
use Phil\InvoicingBundle\Tests\Unit\Infrastructure\DbalInvoiceRepositoryTest;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\Tax\TaxRate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(InvoicingPrivacy::class)]
final class InvoicingPrivacyTest extends TestCase
{
    private Connection $connection;

    private DbalInvoiceRepository $invoices;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DbalInvoiceRepositoryTest::connection();
        $this->invoices = new DbalInvoiceRepository($this->connection);
    }

    public function testTheExportOfAnInvoicePaidInTwo(): void
    {
        $this->invoices->save($this->paid('I-1', 'ann'));
        $this->invoices->save($this->paid('I-2', 'bob'));

        self::assertSame('invoicing', $this->privacy()->module()->value);
        self::assertSame(['invoices' => [[
            'number' => 'INV-I-1',
            'status' => 'paid',
            'issued_on' => '2026-12-01',
            'due_on' => '2026-12-31',
            'name' => 'Ann Example',
            'email' => 'ann@example.org',
            'address' => ['1 Main Street'],
            'currency' => 'CAD',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => 2,
                'unit_price' => '50.00',
                'taxes' => [['code' => 'GST', 'percent' => '5', 'amount' => '5.00']],
            ]],
            'total' => '105.00',
            'paid' => '102.90',
            'discount_taken' => '2.10',
            'balance' => '0.00',
            'payments' => [
                ['received_on' => '2026-12-02', 'amount' => '40.00', 'method' => 'card', 'reference' => 'p1'],
                ['received_on' => '2026-12-03', 'amount' => '62.90', 'method' => 'transfer', 'reference' => 'p2'],
            ],
            'reminded_on' => ['2026-12-02'],
            'void_reason' => null,
        ]]], $this->privacy()->export(DataSubject::fromString('ann')));
    }

    public function testTheExportOfADraftAndOfAVoid(): void
    {
        $draft = Invoice::draft('I-1', Customer::of('ann', 'Ann'), Currency::of('CAD'));
        $draft->void('Typed twice');

        $this->invoices->save($draft);

        $invoices = $this->privacy()->export(DataSubject::fromString('ann'))['invoices'] ?? null;
        self::assertIsArray($invoices);
        self::assertIsArray($invoices[0]);
        self::assertSame([null, 'void', null, null, null, 'Typed twice'], array_map(static fn (string $key): mixed => $invoices[0][$key], ['number', 'status', 'issued_on', 'due_on', 'discount_taken', 'void_reason']));
    }

    public function testACustomerWithoutInvoicesExportsNothing(): void
    {
        $this->invoices->save($this->paid('I-1', 'bob'));

        self::assertSame([], $this->privacy()->export(DataSubject::fromString('ann')));
    }

    public function testTheExportNeverGivesTheInvoicesOfAnotherCase(): void
    {
        $invoices = self::createStub(InvoiceRepository::class);
        $invoices->method('ofCustomer')->willReturn([$this->paid('I-1', 'Ann'), $this->paid('I-2', 'ann')]);

        $export = $this->privacy($invoices)->export(DataSubject::fromString('ann'));

        self::assertIsArray($export['invoices']);
        self::assertTrue(array_is_list($export['invoices']));
        self::assertSame(['INV-I-2'], array_column($export['invoices'], 'number'));
    }

    public function testTheErasureLeavesNoEmailAddressAndKeepsTheRest(): void
    {
        $this->invoices->save($this->paid('I-1', 'ann'));
        $this->invoices->save($this->paid('I-2', 'bob'));
        $this->invoices->save(Invoice::draft('I-3', Customer::of('ann', 'Ann Example', 'ann@example.org'), Currency::of('CAD')));

        $report = $this->privacy()->erase(DataSubject::fromString('ann'));

        self::assertSame('invoicing', $report->module->value);
        self::assertSame([InvoicingTables::INVOICES => ErasureEffect::Redacted], $report->effects);
        self::assertNull($this->invoices->find('I-3'));

        $documents = $this->connection->fetchAllKeyValue('SELECT id, document FROM '.InvoicingTables::INVOICES.' ORDER BY id');
        self::assertIsString($documents['I-1']);
        self::assertStringNotContainsString('ann@example.org', $documents['I-1']);
        self::assertStringContainsString('INV-I-1', $documents['I-1']);
        self::assertStringContainsString('Ann Example', $documents['I-1']);
        self::assertStringContainsString('ann@example.org', \is_string($documents['I-2']) ? $documents['I-2'] : '');

        $this->privacy()->erase(DataSubject::fromString('ann'));
        self::assertSame($documents, $this->connection->fetchAllKeyValue('SELECT id, document FROM '.InvoicingTables::INVOICES.' ORDER BY id'), 'An erasure runs again.');
    }

    private function privacy(?InvoiceRepository $invoices = null): InvoicingPrivacy
    {
        $invoices ??= $this->invoices;

        return new InvoicingPrivacy($invoices, new InvoiceDesk($invoices, new SequentialInvoiceNumbers(), new DbalTransactions($this->connection), new MockClock('2026-12-01'), PaymentTerms::net(30), ReminderPolicy::of()));
    }

    /**
     * 105.00 taxes included, paid in two within the period of a discount of 2 %, with a line sold for someone else.
     */
    private function paid(string $id, string $customer): Invoice
    {
        $cad = Currency::of('CAD');
        $invoice = Invoice::draft($id, Customer::of($customer, 'Ann Example', 'ann@example.org', ['1 Main Street']), $cad);
        $invoice->addLine(InvoiceLine::of('Consulting', 2, Money::of(5_000, $cad), [TaxRate::ofPercent('GST', '5')], Beneficiary::of('artisan-bo', 'share 15 %')));
        $invoice->issue('INV-'.$id, new DateTimeImmutable('2026-12-01'), PaymentTerms::of(30, '2', 10));
        $invoice->recordReminder(new DateTimeImmutable('2026-12-02'));
        $invoice->recordPayment(Payment::of('p1', Money::of(4_000, $cad), new DateTimeImmutable('2026-12-02'), 'card'));
        $invoice->recordPayment(Payment::of('p2', Money::of(6_290, $cad), new DateTimeImmutable('2026-12-03'), 'transfer'));

        return $invoice;
    }
}
