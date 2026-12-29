<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use LogicException;
use Override;
use Phil\InvoicingBundle\Domain\Exception\InvoiceBusy;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\InvoicingBundle\Infrastructure\Doctrine\InvoicingTables;
use Phil\InvoicingBundle\Tests\Fixture\Exception\GivenUp;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(DbalTransactions::class)]
#[CoversClass(InvoiceBusy::class)]
final class DbalTransactionsTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/phil-invoicing-'.bin2hex(random_bytes(6)).'.sqlite';
    }

    #[Override]
    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter([$this->file, $this->file.'-wal', $this->file.'-shm'], file_exists(...)));
    }

    /**
     * In the write-ahead log, SQLite refuses the write of a transaction whose read another connection has outdated.
     */
    public function testAPaymentMadeBetweenTheReadAndTheWriteIsKept(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('PRAGMA journal_mode = WAL');

        $platform = $connection->getDatabasePlatform();

        foreach (InvoicingTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
            $connection->executeStatement($sql);
        }

        $invoices = new DbalInvoiceRepository($connection);
        $invoices->save($this->issued());

        $other = new DbalInvoiceRepository($this->connection());
        $attempts = 0;

        new DbalTransactions($connection)->run(static function () use ($invoices, $other, &$attempts): void {
            $invoice = $invoices->find('I-1') ?? throw new LogicException('No such invoice.');

            if (1 === ++$attempts) {
                $changed = $other->find('I-1') ?? throw new LogicException('No such invoice.');
                $changed->recordPayment(self::payment('second', 400));
                $other->save($changed);
            }

            $invoice->recordPayment(self::payment('first', 600));
            $invoices->save($invoice);
        });

        $invoice = $invoices->find('I-1');
        self::assertSame(2, $attempts);
        self::assertSame(['second', 'first'], array_map(static fn (Payment $payment): string => $payment->reference, $invoice?->payments() ?? []));
        self::assertSame(InvoiceStatus::Paid, $invoice?->status());
    }

    public function testAChangeAlwaysGivenUpIsRefusedAfterFiveAttempts(): void
    {
        $connection = $this->connection();
        $givenUp = new GivenUp('database is locked');
        [$thrown, $attempts] = $this->attempts($connection, $givenUp);

        self::assertInstanceOf(InvoiceBusy::class, $thrown);
        self::assertSame('The database gave the change up 5 times for others made at the same moment. Nothing was changed: try again.', $thrown->getMessage());
        self::assertSame($givenUp, $thrown->getPrevious());
        self::assertSame(5, $attempts);
        self::assertFalse($connection->isTransactionActive());
    }

    public function testAChangeOfAnOpenTransactionIsItsOwnersToRunAgain(): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();

        $givenUp = new GivenUp('deadlock');

        self::assertSame([$givenUp, 1], $this->attempts($connection, $givenUp));
        self::assertSame(1, $connection->getTransactionNestingLevel(), 'Its own savepoint is rolled back, not the transaction of its owner.');
    }

    public function testAnyOtherExceptionIsThrownAtOnce(): void
    {
        $failure = new LogicException('Failed.');

        self::assertSame([$failure, 1], $this->attempts($this->connection(), $failure));
    }

    /**
     * Runs a change that always throws.
     *
     * @return array{Throwable, int} what reached the application, and the times the change was run
     */
    private function attempts(Connection $connection, Throwable $throwable): array
    {
        $attempts = 0;

        try {
            new DbalTransactions($connection)->run(static function () use (&$attempts, $throwable): never {
                ++$attempts;

                throw $throwable;
            });
        } catch (Throwable $thrown) {
            return [$thrown, $attempts];
        }
    }

    private function connection(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->file]);
    }

    private function issued(): Invoice
    {
        $invoice = Invoice::draft('I-1', Customer::of('C-1', 'Ann'), Currency::of('CAD'));
        $invoice->addLine(InvoiceLine::of('Consulting', 1, Money::of(1_000, Currency::of('CAD'))));
        $invoice->issue('INV-1', new DateTimeImmutable('2026-12-01'), PaymentTerms::net(30));

        return $invoice;
    }

    private static function payment(string $reference, int $cents): Payment
    {
        return Payment::of($reference, Money::of($cents, Currency::of('CAD')), new DateTimeImmutable('2026-12-02'), 'card');
    }
}
