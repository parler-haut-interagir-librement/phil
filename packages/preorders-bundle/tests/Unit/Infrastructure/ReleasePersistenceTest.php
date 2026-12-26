<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Deferred\DeferredSaleState;
use Phil\CommerceBundle\Domain\Event\BalanceCalled;
use Phil\CommerceBundle\Domain\Model\DeferredSale;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineDeferredSaleRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Event\PreorderBilled;
use Phil\PreordersBundle\Domain\Event\PreorderCancelled;
use Phil\PreordersBundle\Domain\Event\ReleaseNoticeDue;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Infrastructure\Commerce\CommerceDeferredBilling;
use Phil\PreordersBundle\Infrastructure\Console\ReleaseCommand;
use Phil\PreordersBundle\Infrastructure\Doctrine\DbalPreorderStore;
use Phil\PreordersBundle\Infrastructure\Doctrine\DoctrineUnitOfWork;
use Phil\PreordersBundle\Infrastructure\Doctrine\PreorderTables;
use Phil\PreordersBundle\Tests\Fixtures\Commerce;
use Phil\PreordersBundle\Tests\Fixtures\Orders;
use Phil\PreordersBundle\Tests\Fixtures\RecordingDispatcher;
use Phil\PreordersBundle\Tests\Fixtures\ResettableManagerRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * What the release writes in the database, the deferred sales kept by the ORM and the pre-orders by DBAL, on one
 * connection: a run whose application flushes nothing.
 */
#[CoversClass(DoctrineUnitOfWork::class)]
#[CoversClass(Preorders::class)]
#[CoversClass(ReleaseCommand::class)]
final class ReleasePersistenceTest extends TestCase
{
    private Connection $connection;

    private EntityManager $entityManager;

    private ResettableManagerRegistry $registry;

    private Payments $payments;

    private DeferredSales $sales;

    private RecordingDispatcher $dispatcher;

    private Preorders $preorders;

    private Order $order;

    #[Override]
    protected function setUp(): void
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([]));
        $config->enableNativeLazyObjects(true);

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->registry = new ResettableManagerRegistry(fn (): EntityManager => new EntityManager($this->connection, $config));
        $this->entityManager = $this->registry->entityManager;
        $schema = new SchemaTool($this->entityManager)->getSchemaFromMetadata([$this->entityManager->getClassMetadata(DeferredSale::class)]);

        foreach (PreorderTables::configure($schema)->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $commerce = new Commerce();
        $this->payments = new Payments([$commerce], $commerce);
        $this->dispatcher = new RecordingDispatcher();
        $this->sales = new DeferredSales(new DoctrineDeferredSaleRepository($this->entityManager), $this->payments, [], $this->dispatcher);
        $clock = new MockClock('2027-03-01 09:00:00', 'UTC');
        $this->preorders = new Preorders(new DbalPreorderStore($this->connection), new CommerceDeferredBilling($this->sales), new DoctrineUnitOfWork($this->entityManager, $this->registry), $clock, $this->dispatcher, new DateInterval('PT0S'));
        $this->dispatcher->listener = function (object $event): void {
            if ($event instanceof ReleaseNoticeDue) {
                $this->preorders->confirmNotice($event->orderNumber);
            }
        };

        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->order = $this->placed('1');
    }

    public function testTheCommandWritesTheBalanceItCalls(): void
    {
        $this->command('deck');
        $this->entityManager->clear();

        self::assertSame(PreorderState::Billed, $this->preorders->find('1')?->state());
        self::assertSame(DeferredSaleState::BalanceDue, $this->sales->find('1')?->state());
        self::assertSame(800, $this->preorders->amountDue($this->order)->minorUnits);
    }

    public function testTheCommandWritesTheSalesItGivesUp(): void
    {
        $this->command('deck', true);
        $this->entityManager->clear();

        self::assertSame(PreorderState::Cancelled, $this->preorders->find('1')?->state());
        self::assertSame(DeferredSaleState::Cancelled, $this->sales->find('1')?->state());
    }

    public function testTheEventsOfTheBundleComeOnceTheWorkIsCommitted(): void
    {
        $during = [];
        $confirm = $this->dispatcher->listener;
        $this->dispatcher->listener = function (object $event) use (&$during, $confirm): void {
            $confirm?->__invoke($event);

            if ($event instanceof BalanceCalled || $event instanceof PreorderBilled) {
                $during[$event::class] = $this->connection->isTransactionActive();
            }
        };
        $this->command('deck');

        self::assertSame([BalanceCalled::class => true, PreorderBilled::class => false], $during);
    }

    public function testACancelledPreorderIsToldOnceCommitted(): void
    {
        $active = null;
        $this->dispatcher->listener = function (object $event) use (&$active): void {
            if ($event instanceof PreorderCancelled) {
                $active = $this->connection->isTransactionActive();
            }
        };
        $this->command('deck', true);

        self::assertFalse($active);
    }

    public function testACancellationWhoseListenerFailedIsToldAgainByTheNextRun(): void
    {
        $told = 0;
        $this->dispatcher->listener = function (object $event) use (&$told): void {
            if ($event instanceof PreorderCancelled) {
                1 === ++$told ? throw new RuntimeException('The refund failed.') : $this->preorders->confirmCancellation($event->orderNumber);
            }
        };

        $tester = $this->command('deck', true);
        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Pre-order "1" failed: The refund failed.', $tester->getDisplay());

        $this->entityManager->clear();
        self::assertSame(DeferredSaleState::Cancelled, $this->sales->find('1')?->state());

        $this->command('deck', true);
        $this->command('deck', true);
        self::assertSame(2, $told);
    }

    public function testABillingWhoseListenerFailedIsToldAgainByTheNextRun(): void
    {
        $told = 0;
        $confirmNotice = $this->dispatcher->listener;
        $this->dispatcher->listener = function (object $event) use (&$told, $confirmNotice): void {
            $confirmNotice?->__invoke($event);

            if ($event instanceof PreorderBilled) {
                1 === ++$told ? throw new RuntimeException('The charge failed.') : $this->preorders->confirmBilling($event->orderNumber);
            }
        };

        self::assertStringContainsString('Pre-order "1" failed: The charge failed.', $this->command('deck')->getDisplay());

        $this->entityManager->clear();
        self::assertSame(DeferredSaleState::BalanceDue, $this->sales->find('1')?->state());

        $this->command('deck');
        $this->command('deck');
        self::assertSame(2, $told);
    }

    #[TestWith(['billed'])]
    #[TestWith(['lapsed'])]
    public function testAPreorderClosedBeforeTheUpgradeIsNeverToldAgain(string $state): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $this->connection->executeStatement($platform->getDropTableSQL(PreorderTables::PREORDERS));
        $this->connection->executeStatement('CREATE TABLE '.PreorderTables::PREORDERS.' (order_number VARCHAR(64) NOT NULL PRIMARY KEY, release_key VARCHAR(64) NOT NULL, items CLOB NOT NULL, placed_at VARCHAR(26) NOT NULL, announced_total BIGINT NOT NULL, currency VARCHAR(3) NOT NULL, state VARCHAR(16) NOT NULL, noticed_at VARCHAR(26) DEFAULT NULL, closed_at VARCHAR(26) DEFAULT NULL, reminded_at VARCHAR(26) DEFAULT NULL, reminders_stopped BOOLEAN DEFAULT 0 NOT NULL)');
        $this->connection->insert(PreorderTables::PREORDERS, ['order_number' => '1', 'release_key' => 'deck', 'items' => '[["box",1,"on_release"]]', 'placed_at' => '2026-12-01 10:00:00.000000', 'announced_total' => 1_000, 'currency' => 'CAD', 'state' => $state, 'noticed_at' => '2027-01-01 10:00:00.000000', 'closed_at' => '2027-01-08 10:00:00.000000']);
        $this->connection->update(PreorderTables::RELEASES, ['state' => 'released', 'released_at' => '2027-01-01 10:00:00.000000'], ['release_key' => 'deck']);

        foreach (['notice_requested_at', 'cancellation_due_at', 'billing_due_at'] as $column) {
            $this->connection->executeStatement('ALTER TABLE '.PreorderTables::PREORDERS.' ADD '.$column.' VARCHAR(26) DEFAULT NULL');
        }

        $told = 0;
        $this->dispatcher->listener = static function () use (&$told): void {
            ++$told;
        };

        self::assertSame([], $this->preorders->release('deck'));
        self::assertSame($state, $this->preorders->find('1')?->state()->value);
        self::assertSame(DeferredSaleState::AwaitingBalance, $this->sales->find('1')?->state());

        // What UPGRADE.md gives for a buyer who was never charged.
        $this->connection->executeStatement('UPDATE '.PreorderTables::PREORDERS." SET billing_due_at = closed_at WHERE state IN ('billed', 'lapsed') AND order_number IN ('1')");
        self::assertSame(['1'], $this->preorders->release('deck'));
        self::assertSame(1, $told, 'Told for the row filled by hand only.');
    }

    public function testABalanceThatIsNotWrittenLeavesThePreorderOpen(): void
    {
        $this->preorders->release('deck');
        $this->dispatcher->listener = static function (object $event): void {
            if ($event instanceof BalanceCalled) {
                throw new RuntimeException('The core listener failed.');
            }
        };

        self::assertStringContainsString('Pre-order "1" failed: The core listener failed.', $this->command('deck')->getDisplay());

        self::assertSame(PreorderState::Open, $this->preorders->find('1')?->state());
        self::assertSame('awaiting_balance', $this->connection->fetchOne('SELECT state FROM '.$this->entityManager->getClassMetadata(DeferredSale::class)->getTableName()));
    }

    public function testABalanceThatCannotBeCalledDoesNotStopTheNextOnes(): void
    {
        $this->placed('2');
        $this->placed('3');
        $confirmNotice = $this->dispatcher->listener;
        $this->dispatcher->listener = static function (object $event) use ($confirmNotice): void {
            $confirmNotice?->__invoke($event);

            if ($event instanceof BalanceCalled && '2' !== $event->orderNumber) {
                throw new RuntimeException('The core listener failed.');
            }
        };

        $tester = $this->command('deck', batch: 1);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame(['manager', 'manager'], $this->registry->resets);
        $this->entityManager->clear();
        self::assertSame([PreorderState::Open, PreorderState::Billed, PreorderState::Open], array_map(fn (string $number): ?PreorderState => $this->preorders->find($number)?->state(), ['1', '2', '3']));
        self::assertSame([DeferredSaleState::AwaitingBalance, DeferredSaleState::BalanceDue, DeferredSaleState::AwaitingBalance], array_map(fn (string $number): ?DeferredSaleState => $this->sales->find($number)?->state(), ['1', '2', '3']));

        $this->dispatcher->listener = null;
        self::assertSame(Command::SUCCESS, $this->command('deck')->getStatusCode());
        self::assertSame(PreorderState::Billed, $this->preorders->find('1')?->state());
    }

    public function testAnEntityManagerClosedByAListenerDoesNotStopTheNextOnes(): void
    {
        $this->placed('2');
        $confirmNotice = $this->dispatcher->listener;
        $this->dispatcher->listener = function (object $event) use ($confirmNotice): void {
            $confirmNotice?->__invoke($event);

            if ($event instanceof PreorderBilled && '1' === $event->orderNumber) {
                $this->entityManager->close();

                throw new RuntimeException('The flush of the application failed.');
            }
        };

        self::assertStringNotContainsString('Pre-order "2" failed', $this->command('deck')->getDisplay());
        self::assertSame(PreorderState::Billed, $this->preorders->find('2')?->state());
    }

    public function testTheNamedEntityManagerIsReset(): void
    {
        $registry = $this->createMock(ManagerRegistry::class);
        $registry->expects($this->once())->method('resetManager')->with('shop');

        $this->expectExceptionObject(new RuntimeException('Not written.'));
        new DoctrineUnitOfWork($this->entityManager, $registry, 'shop')->transactional(static fn (): never => throw new RuntimeException('Not written.'));
    }

    public function testWithoutARegistryTheFailureItselfIsThrown(): void
    {
        $this->expectExceptionObject(new RuntimeException('Not written.'));
        new DoctrineUnitOfWork($this->entityManager)->transactional(static fn (): never => throw new RuntimeException('Not written.'));
    }

    /**
     * An order placed for the release, its deposit paid, as another process left it.
     */
    private function placed(string $number): Order
    {
        $at = new DateTimeImmutable('2027-03-01 09:00:00 UTC');
        $order = Orders::placed($number);
        $this->preorders->place($order, 'deck', Deposit::share(2_000));
        [$payment] = $this->payments->start($order, 'card', $at, Money::of(200, Currency::of('CAD')));
        $payment->apply(PaymentNotification::of('n'.$number, (string) $payment->externalReference(), PaymentEvent::Captured));
        $this->sales->recordPayments($order, $at);
        $this->entityManager->flush();
        $this->entityManager->clear();

        return $order;
    }

    private function command(string $release, bool $cancel = false, int $batch = Preorders::DEFAULT_BATCH): CommandTester
    {
        $application = new Application();
        $application->addCommand(new ReleaseCommand($this->preorders));

        $tester = new CommandTester($application->find('phil:preorders:release'));
        $tester->execute(['release' => $release, '--cancel' => $cancel, '--batch' => (string) $batch]);

        return $tester;
    }
}
