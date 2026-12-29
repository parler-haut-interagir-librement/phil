<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Application\DocumentRegister;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineDocumentNumbering;
use Phil\CommerceBundle\Infrastructure\Doctrine\Entity\DocumentSequence;
use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\ReminderPolicy;
use Phil\InvoicingBundle\Infrastructure\Commerce\InvoiceDocumentTypes;
use Phil\InvoicingBundle\Infrastructure\Commerce\RegisterInvoiceNumbers;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\InvoicingBundle\Tests\Fixture\Exception\GivenUp;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Invoices issued one after the other with the store and the numbers of production: the tables of this bundle and the
 * counter of phil/commerce-bundle on one connection.
 */
#[CoversClass(DbalTransactions::class)]
#[CoversClass(RegisterInvoiceNumbers::class)]
final class IssuedNumbersTest extends TestCase
{
    private EntityManager $entityManager;

    private InvoiceDesk $desk;

    #[Override]
    protected function setUp(): void
    {
        $connection = DbalInvoiceRepositoryTest::connection();
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($connection, $configuration);
        new SchemaTool($this->entityManager)->createSchema([$this->entityManager->getClassMetadata(DocumentSequence::class)]);
        $this->desk = $this->desk($this->numbers());
    }

    public function testEachInvoiceTakesTheNextNumber(): void
    {
        $first = $this->draft();
        $second = $this->draft();
        $third = $this->draft();

        $this->desk->issue($first);
        $this->desk->issue($second);
        // As the next request does.
        $this->entityManager->clear();
        $this->desk->issue($third);

        self::assertSame(
            ['INV-00000001', 'INV-00000002', 'INV-00000003'],
            array_map(fn (string $id): ?string => $this->desk->get($id)->number(), [$first, $second, $third]),
        );
    }

    public function testARefusedIssueGivesItsNumberBack(): void
    {
        $empty = $this->desk->draft(Customer::of('C-1', 'Alice'), Currency::of('CAD'))->id;

        try {
            $this->desk->issue($empty);
            self::fail('An invoice without a line was issued.');
        } catch (InvalidInvoice) {
        }

        self::assertSame('INV-00000001', $this->desk->issue($this->draft())->number());
    }

    /**
     * As phil/commerce-bundle left the table before 0.8.0-alpha: the invoices are stored, and the counter still at 0.
     */
    public function testASeriesWhoseCounterWasNotStoredGoesOnAfterItsInvoices(): void
    {
        $this->desk->issue($this->draft());
        $this->desk->issue($this->draft());
        $this->entityManager->getConnection()->executeStatement('UPDATE phil_commerce_document_sequence SET last_number = 0');

        self::assertSame('INV-00000003', $this->desk->issue($this->draft())->number());
        self::assertSame('INV-00000004', $this->desk->issue($this->draft())->number());
    }

    public function testAnIssueRunAgainTakesOneNumber(): void
    {
        $numbers = new class($this->numbers()) implements InvoiceNumbers {
            public int $taken = 0;

            public function __construct(private readonly InvoiceNumbers $numbers)
            {
            }

            public function next(): string
            {
                $number = $this->numbers->next();

                return 1 === ++$this->taken ? throw new GivenUp('deadlock') : $number;
            }
        };

        self::assertSame('INV-00000001', $this->desk($numbers)->issue($this->draft())->number());
        self::assertSame(2, $numbers->taken);
        self::assertSame('INV-00000002', $this->desk->issue($this->draft())->number());
    }

    private function numbers(): InvoiceNumbers
    {
        return new RegisterInvoiceNumbers(
            new DocumentRegister([new InvoiceDocumentTypes()], new DoctrineDocumentNumbering($this->entityManager, [], 8)),
            new DbalInvoiceRepository($this->entityManager->getConnection()),
        );
    }

    private function desk(InvoiceNumbers $numbers): InvoiceDesk
    {
        $connection = $this->entityManager->getConnection();

        return new InvoiceDesk(new DbalInvoiceRepository($connection), $numbers, new DbalTransactions($connection), new MockClock('2026-12-01'), PaymentTerms::of(30), ReminderPolicy::of([1]));
    }

    private function draft(): string
    {
        $id = $this->desk->draft(Customer::of('C-1', 'Alice'), Currency::of('CAD'))->id;
        $this->desk->addLine($id, InvoiceLine::of('Work', 1, Money::of(1_000, Currency::of('CAD'))));

        return $id;
    }
}
