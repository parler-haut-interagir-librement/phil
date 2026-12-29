<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\InvoicingBundle\Domain\InvoiceStatus;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\Payment;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\InvoicingBundle\Infrastructure\Doctrine\InvoicingTables;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Two changes of one invoice of 10.00 CAD at once, on a real server read from the environment: the second one, in a
 * process of its own, waits for the first one's lock, then starts from what the first one saved.
 */
abstract class ServerInvoiceLockTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    /**
     * @return iterable<string, array{int, string, string, InvoiceStatus, list<string>}>
     */
    public static function changes(): iterable
    {
        yield 'two payments that settle it together' => [400, '600', 'done 1', InvoiceStatus::Paid, ['first', 'second']];
        yield 'two payments above its total together' => [700, '600', 'refused', InvoiceStatus::Open, ['first']];
        yield 'a payment, then a void' => [400, 'void', 'refused', InvoiceStatus::Open, ['first']];
    }

    /**
     * @param list<string> $payments
     */
    #[DataProvider('changes')]
    public function testTheSecondChangeStartsFromTheFirst(int $first, string $second, string $outcome, InvoiceStatus $status, array $payments): void
    {
        $connection = $this->connection();
        $desk = InvoiceLockStage::desk($connection);
        $id = $this->issued($connection);

        $connection->beginTransaction();
        $desk->recordPayment($id, 'first', Money::of($first, Currency::of('CAD')), 'card');

        $process = $this->change($id, $second);
        usleep(400_000);
        self::assertTrue($process->isRunning(), 'The second change waits for the first one. '.$process->getErrorOutput());

        $connection->commit();
        $process->wait();

        self::assertSame("ready\n".$outcome, trim($process->getOutput()), $process->getErrorOutput());
        $invoice = $desk->get($id);
        self::assertSame($status, $invoice->status());
        self::assertSame($payments, array_map(static fn (Payment $payment): string => $payment->reference, $invoice->payments()));
    }

    public function testADeadlockIsRunAgain(): void
    {
        $connection = $this->connection();
        $one = $this->issued($connection);
        $other = $this->issued($connection);
        $invoices = new DbalInvoiceRepository($connection);
        $process = null;
        $attempts = 0;

        new DbalTransactions($connection)->run(function () use ($invoices, $one, $other, &$process, &$attempts): void {
            ++$attempts;
            $invoices->findForChange($one);
            $process ??= $this->change($other, $one);
            $invoices->findForChange($other);
        });

        self::assertInstanceOf(Process::class, $process);
        $process->wait();
        self::assertSame(1, preg_match('/^ready\ndone (\d)$/', trim($process->getOutput()), $matches), $process->getOutput().$process->getErrorOutput());
        self::assertSame(3, $attempts + (int) $matches[1], 'The change the server gave up is the only one run again.');
    }

    public function testTheOverdueInvoicesAPageAfterTheOther(): void
    {
        $connection = $this->connection();
        $invoices = new DbalInvoiceRepository($connection);
        $ids = [$this->issued($connection), $this->issued($connection), $this->issued($connection)];
        $on = new DateTimeImmutable('2027-01-01');

        $page = $invoices->overdue($on, 2);
        self::assertSame(\array_slice($ids, 0, 2), array_map(static fn (Invoice $invoice): string => $invoice->id, $page));
        self::assertSame([$ids[2]], array_map(static fn (Invoice $invoice): string => $invoice->id, $invoices->overdue($on, 2, $page[1])));
    }

    public function testACustomerIsForgottenByteByByte(): void
    {
        $connection = $this->connection();
        $desk = InvoiceLockStage::desk($connection);
        $draft = $desk->draft(Customer::of('ann', 'Ann', 'ann@example.org'), Currency::of('CAD'))->id;
        $paid = $this->issued($connection, 'ann');
        $desk->recordPayment($paid, 'p1', Money::of(1_000, Currency::of('CAD')), 'card');
        $others = $desk->draft(Customer::of('Ann', 'Ann', 'other@example.org'), Currency::of('CAD'))->id;

        $desk->forgetCustomer('ann');

        $invoices = new DbalInvoiceRepository($connection);
        self::assertNull($invoices->find($draft));
        self::assertNull($invoices->find($paid)?->customer->email);
        self::assertSame('other@example.org', $invoices->find($others)?->customer->email);
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    private function change(string $id, string $change): Process
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $process = new Process([$php, __DIR__.'/change-invoice.php', $this->url(), $id, $change]);
        $process->start();
        $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));

        return $process;
    }

    private function issued(Connection $connection, string $customer = 'C-1'): string
    {
        $desk = InvoiceLockStage::desk($connection);
        $id = $desk->draft(Customer::of($customer, 'Ann', 'ann@example.org'), Currency::of('CAD'))->id;
        $desk->addLine($id, InvoiceLine::of('Consulting', 1, Money::of(1_000, Currency::of('CAD'))));
        $invoices = new DbalInvoiceRepository($connection);
        $invoice = $desk->get($id);
        $invoice->issue('INV-'.substr($id, -8), new DateTimeImmutable('2026-12-01'), PaymentTerms::net(30));

        $invoices->save($invoice);

        return $id;
    }

    /**
     * The connection to the server, with the table created afresh.
     */
    private function connection(): Connection
    {
        $this->connection = InvoiceLockStage::connection($this->url());
        $platform = $this->connection->getDatabasePlatform();
        $this->connection->executeStatement('DROP TABLE IF EXISTS '.InvoicingTables::INVOICES);

        foreach (InvoicingTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
            $this->connection->executeStatement($sql);
        }

        return $this->connection;
    }

    private function url(): string
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return $url;
    }
}
