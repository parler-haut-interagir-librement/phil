<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Schema\Schema;
use LogicException;
use Override;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanChanged;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\DbalPaymentPlans;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\PaymentPlanTables;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\AbstractLogger;
use Stringable;

#[CoversClass(DbalPaymentPlans::class)]
#[CoversClass(PaymentPlanTables::class)]
final class DbalPaymentPlansTest extends PaymentPlanRepositoryContract
{
    private ?Connection $connection = null;

    #[Override]
    protected function repository(?Middleware $middleware = null): PaymentPlanRepository
    {
        $configuration = new Configuration();
        $configuration->setMiddlewares($middleware instanceof Middleware ? [$middleware] : []);

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration);

        foreach (PaymentPlanTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $connection->beginTransaction();
        $this->connection = $connection;

        return new DbalPaymentPlans($connection);
    }

    /**
     * The deferred sale waits for the flush: written apart, a plan could outlive a sale that never was.
     */
    public function testAPlanIsWrittenInATransactionOnly(): void
    {
        $plans = $this->repository();
        self::assertNotNull($this->connection);
        $plan = $this->plan('A-1');
        $plans->add($plan);
        $this->connection->rollBack();
        self::assertNull($plans->find('A-1'));

        foreach ([$plans->add(...), $plans->update(...)] as $write) {
            try {
                $write($plan);
                self::fail('A write outside a transaction is refused.');
            } catch (LogicException $logicException) {
                self::assertStringContainsString('wrapInTransaction()', $logicException->getMessage());
            }
        }

        self::assertNull($plans->find('A-1'));
    }

    /**
     * SQLite's `RTRIM` collation ignores the spaces that end a text, as MySQL's `utf8mb4_bin` does.
     */
    public function testAFinalSpaceNeverFindsThePlanOfAnotherNumber(): void
    {
        $plans = $this->repository();
        $plans->add($this->plan('A-1'));

        $connection = $this->connection;
        self::assertNotNull($connection);
        $connection->executeStatement('CREATE TABLE copy AS SELECT * FROM '.PaymentPlanTables::PLAN);
        $connection->executeStatement('DROP TABLE '.PaymentPlanTables::PLAN);
        $connection->executeStatement('CREATE TABLE '.PaymentPlanTables::PLAN.' (order_number TEXT COLLATE RTRIM, terms, currency, paid, grace_days, status, opened_at, time_zone, closed_at, next_due_at, correct_by, due_again_at, version)');
        $connection->executeStatement('INSERT INTO '.PaymentPlanTables::PLAN.' SELECT * FROM copy');

        self::assertSame('A-1', $plans->find('A-1')?->orderNumber);
        self::assertNull($plans->find('A-1 '));

        try {
            $plans->update($this->plan('A-1 '));
            self::fail('The plan of another order is never written over.');
        } catch (PaymentPlanChanged) {
            self::assertSame(1, $plans->find('A-1')->version());
        }
    }

    public function testABatchReadsTheSchedulesTogether(): void
    {
        $queries = new class extends AbstractLogger {
            public int $reads = 0;

            public string $last = '';

            #[Override]
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->last = \is_string($context['sql'] ?? null) ? $context['sql'] : '';
                $this->reads += (int) str_starts_with($this->last, 'SELECT');
            }
        };
        $plans = $this->repository(new Middleware($queries));
        self::assertSame([], $plans->due(new DateTimeImmutable('2027-01-15'), 10));
        self::assertSame(1, $queries->reads);

        foreach (['A', 'B', 'C'] as $orderNumber) {
            $plans->add($this->plan($orderNumber));
        }

        $queries->reads = 0;
        $due = $plans->due(new DateTimeImmutable('2027-01-15'), 5);

        self::assertSame(2, $queries->reads);
        self::assertStringEndsWith(' WHERE order_number IN (?, ?, ?) ORDER BY position', $queries->last, 'The other schedules stay in the table.');
        self::assertCount(3, $due);

        foreach ($due as $plan) {
            self::assertCount(3, $plan->instalments);
        }
    }
}
