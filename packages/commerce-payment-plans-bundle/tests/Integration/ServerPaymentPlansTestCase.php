<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanChanged;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\Instalment;
use Phil\CommercePaymentPlansBundle\Domain\PaymentPlan;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\DbalPaymentPlans;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\PaymentPlanTables;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * The payment plans on a real server read from the environment.
 */
abstract class ServerPaymentPlansTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->connectionOfTheVersionBefore();
        $plans = new DbalPaymentPlans($connection);
        $connection->transactional(function () use ($plans): void {
            $plans->add($this->plan('A-1', 10_000));
            $plans->add($this->plan('B-1', 20_000));
        });
        $rows = $this->rows($connection);

        $this->migrate($connection);

        self::assertSame($rows, $this->rows($connection));
        self::assertNull($plans->find('a-1'));
        self::assertNull($plans->find('A-1 '));

        $connection->transactional(function () use ($plans): void {
            $plans->add($this->plan('a-1', 30_000));
        });

        foreach (['A-1' => 10_000, 'B-1' => 20_000, 'a-1' => 30_000] as $order => $total) {
            $plan = $plans->find($order);
            self::assertSame($order, $plan?->orderNumber);
            self::assertSame($total, array_sum(array_map(static fn (Instalment $instalment): int => $instalment->amount->minorUnits, $plan->instalments)));
        }
    }

    public function testAPlanIsNeverWrittenUnderANumberThatDiffersByAFinalSpace(): void
    {
        $connection = $this->connectionOfTheVersionBefore();
        $this->migrate($connection);
        $plans = new DbalPaymentPlans($connection);
        $connection->transactional(function () use ($plans): void {
            $plans->add($this->plan('A-1', 10_000));
        });
        $rows = $this->rows($connection);

        try {
            $connection->transactional(function () use ($plans): void {
                $plans->update($this->plan('A-1 ', 20_000));
            });
            self::fail('The plan of another order is never written over.');
        } catch (PaymentPlanChanged) {
            self::assertSame($rows, $this->rows($connection));
        }

        if ($connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            // utf8mb4_bin holds one of the two: the second is refused.
            $this->expectException(PaymentPlanRefused::class);
        }

        $connection->transactional(function () use ($plans): void {
            $plans->add($this->plan('A-1 ', 20_000));
        });
        self::assertSame('A-1 ', $plans->find('A-1 ')?->orderNumber);
        self::assertSame('A-1', $plans->find('A-1')?->orderNumber);
    }

    /**
     * @return list<list<array<string, mixed>>>
     */
    private function rows(Connection $connection): array
    {
        return [
            $connection->fetchAllAssociative('SELECT * FROM '.PaymentPlanTables::PLAN.' ORDER BY order_number'),
            $connection->fetchAllAssociative('SELECT * FROM '.PaymentPlanTables::INSTALMENT.' ORDER BY order_number, position'),
        ];
    }

    private function plan(string $order, int $total): PaymentPlan
    {
        return PaymentPlan::open($order, Money::of($total, Currency::of('CAD')), new PlanTerms('three_months', 3, 'P1M', Money::zero(Currency::of('CAD'))), new DateTimeImmutable('2026-12-01 10:00:00 UTC'))[0];
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Brings the tables to those the listener declares, as `doctrine:migrations:diff` does, and checks that the next
     * diff is empty.
     */
    private function migrate(Connection $connection): void
    {
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new SchemaListener($connection)->postGenerateSchema($event);
        $manager = $connection->createSchemaManager();

        foreach ($event->getSchema()->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }
    }

    /**
     * The tables of the version before, whose listener gave no platform: they fold case and accents on MySQL. Only the
     * package's own, since the server is shared with the tests of other packages.
     */
    private function connectionOfTheVersionBefore(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $manager = $connection->createSchemaManager();

        foreach (PaymentPlanTables::configure(Schema::editor()->create())->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $manager->createTable($table);
        }

        return $connection;
    }
}
