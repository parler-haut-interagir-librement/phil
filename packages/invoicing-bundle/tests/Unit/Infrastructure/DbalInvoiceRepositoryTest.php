<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\InvoicingBundle\Domain\Exception\InvalidInvoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\InvoicingBundle\Infrastructure\Doctrine\InvoicingTables;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use UnexpectedValueException;

#[CoversClass(DbalInvoiceRepository::class)]
#[CoversClass(DbalTransactions::class)]
#[CoversClass(InvoicingTables::class)]
final class DbalInvoiceRepositoryTest extends InvoiceRepositoryContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = self::connection();
    }

    public function testTheColumnsTheQueriesRead(): void
    {
        new DbalInvoiceRepository($this->connection)->save($this->invoice('I-1', 'C-1', 'INV-1', '2026-12-01'));

        self::assertSame(
            ['id' => 'I-1', 'number' => 'INV-1', 'customer_reference' => 'C-1', 'status' => 'open', 'due_on' => '2026-12-31'],
            $this->connection->fetchAssociative('SELECT id, number, customer_reference, status, due_on FROM '.InvoicingTables::INVOICES),
        );
    }

    public function testASaveThatChangesNothingInsertsNothing(): void
    {
        $repository = new DbalInvoiceRepository($this->connection);
        $invoice = $this->invoice('I-1', 'C-1', null, null);
        $repository->save($invoice);
        $repository->save($invoice);

        self::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.InvoicingTables::INVOICES));
    }

    public function testADocumentTheBundleRefusesIsNotRead(): void
    {
        $this->connection->insert(InvoicingTables::INVOICES, ['id' => 'I-1', 'customer_reference' => 'C-1', 'status' => 'draft', 'document' => '{}']);

        $this->expectException(InvalidInvoice::class);

        new DbalInvoiceRepository($this->connection)->find('I-1');
    }

    public function testARowOfAnotherTypeIsRefused(): void
    {
        $this->connection->executeStatement('DROP TABLE '.InvoicingTables::INVOICES);
        $this->connection->executeStatement('CREATE TABLE '.InvoicingTables::INVOICES.' (id INTEGER, number TEXT, customer_reference TEXT, status TEXT, due_on TEXT, document TEXT)');
        $this->connection->insert(InvoicingTables::INVOICES, ['id' => 7, 'customer_reference' => 'C-1', 'status' => 'draft', 'document' => '{}']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('A row of the invoices has no identifier or no document.');

        new DbalInvoiceRepository($this->connection)->ofCustomer('C-1');
    }

    public function testAChangeIsRolledBackWithItsTransaction(): void
    {
        $repository = new DbalInvoiceRepository($this->connection);
        $transactions = new DbalTransactions($this->connection);

        self::assertSame('kept', $transactions->run(function () use ($repository): string {
            self::assertTrue($this->connection->isTransactionActive());
            $repository->save($this->invoice('I-1', 'C-1', null, null));

            return 'kept';
        }));

        try {
            $transactions->run(function () use ($repository): never {
                $repository->save($this->invoice('I-2', 'C-1', null, null));

                throw new RuntimeException('Failed.');
            });
        } catch (RuntimeException) {
        }

        self::assertNotNull($repository->find('I-1'));
        self::assertNull($repository->find('I-2'));
        self::assertFalse($this->connection->isTransactionActive());
    }

    public static function connection(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $platform = $connection->getDatabasePlatform();

        foreach (InvoicingTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }

    #[Override]
    protected function repository(): InvoiceRepository
    {
        return new DbalInvoiceRepository($this->connection);
    }
}
