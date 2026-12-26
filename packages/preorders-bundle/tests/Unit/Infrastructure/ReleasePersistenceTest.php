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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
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
        $this->entityManager = new EntityManager($this->connection, $config);
        $schema = new SchemaTool($this->entityManager)->getSchemaFromMetadata([$this->entityManager->getClassMetadata(DeferredSale::class)]);

        foreach (PreorderTables::configure($schema)->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $commerce = new Commerce();
        $payments = new Payments([$commerce], $commerce);
        $this->dispatcher = new RecordingDispatcher();
        $this->sales = new DeferredSales(new DoctrineDeferredSaleRepository($this->entityManager), $payments, [], $this->dispatcher);
        $clock = new MockClock('2027-03-01 09:00:00', 'UTC');
        $this->preorders = new Preorders(new DbalPreorderStore($this->connection), new CommerceDeferredBilling($this->sales), new DoctrineUnitOfWork($this->entityManager), $clock, $this->dispatcher, new DateInterval('PT0S'));
        $this->dispatcher->listener = function (object $event): void {
            if ($event instanceof ReleaseNoticeDue) {
                $this->preorders->confirmNotice($event->orderNumber);
            }
        };

        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01 UTC'));
        $this->order = Orders::placed('1');
        $this->preorders->place($this->order, 'deck', Deposit::share(2_000));
        [$payment] = $payments->start($this->order, 'card', $clock->now(), Money::of(200, Currency::of('CAD')));
        $payment->apply(PaymentNotification::of('n1', (string) $payment->externalReference(), PaymentEvent::Captured));
        $this->sales->recordPayments($this->order, $clock->now());
        $this->entityManager->flush();
        $this->entityManager->clear();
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

        try {
            $this->command('deck', true);
            self::fail('The failure was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The refund failed.', $runtimeException->getMessage());
        }

        $this->entityManager->clear();
        self::assertSame(DeferredSaleState::Cancelled, $this->sales->find('1')?->state());

        $this->command('deck', true);
        $this->command('deck', true);
        self::assertSame(2, $told);
    }

    public function testABalanceThatIsNotWrittenLeavesThePreorderOpen(): void
    {
        $this->preorders->release('deck');
        $this->dispatcher->listener = static function (object $event): void {
            if ($event instanceof BalanceCalled) {
                throw new RuntimeException('The core listener failed.');
            }
        };

        try {
            $this->command('deck');
            self::fail('The failure was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The core listener failed.', $runtimeException->getMessage());
        }

        self::assertSame(PreorderState::Open, $this->preorders->find('1')?->state());
        self::assertSame('awaiting_balance', $this->connection->fetchOne('SELECT state FROM '.$this->entityManager->getClassMetadata(DeferredSale::class)->getTableName()));
    }

    private function command(string $release, bool $cancel = false): void
    {
        $application = new Application();
        $application->addCommand(new ReleaseCommand($this->preorders));
        new CommandTester($application->find('phil:preorders:release'))->execute(['release' => $release, '--cancel' => $cancel]);
    }
}
