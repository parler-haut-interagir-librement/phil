<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\SchemaTool;
use Exception;
use LogicException;
use Override;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Application\Refunds;
use Phil\CommerceBundle\Domain\Exception\LockLost;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Exception\RefundNotExecuted;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\Refund\RefundState;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrinePaymentLock;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrinePaymentRepository;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineRefundRepository;
use Phil\CommerceBundle\Infrastructure\Doctrine\RetriedTransaction;
use Phil\CommerceBundle\Infrastructure\Doctrine\SingleStepRefunds;
use Phil\CommerceBundle\Tests\Unit\Support\FakeGateway;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refund in one step whose commit, or whose processor, fails: the money leaves under one key, however often it is
 * asked for.
 */
#[CoversClass(SingleStepRefunds::class)]
#[CoversClass(RefundNotExecuted::class)]
final class SingleStepRefundsTest extends TestCase
{
    private const string AT = '2026-11-20T10:00:00Z';

    private EntityManager $entityManager;

    private Connection $connection;

    private FakeGateway $gateway;

    private string $paymentId;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->entityManager = new EntityManager($this->connection, $configuration);
        new SchemaTool($this->entityManager)->createSchema([$this->entityManager->getClassMetadata(Payment::class), $this->entityManager->getClassMetadata(Refund::class)]);
        $this->gateway = new FakeGateway('card');

        $payment = Payment::create(Order::open('2026-0001', Currency::of('CAD')), 'card', $this->cad(4_000), new DateTimeImmutable(self::AT));
        $payment->handOver(PaymentStart::of('pi_1'));
        $payment->apply(PaymentNotification::of('evt_1', 'pi_1', PaymentEvent::Captured, $this->cad(4_000)));

        $this->entityManager->persist($payment);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->paymentId = $payment->id;
    }

    public function testARefundWhoseCommitFailsOnceTheProcessorIsAskedIsTakenUpUnderTheSameKey(): void
    {
        $this->failTheCommitThatFollowsTheGateway();

        try {
            $this->refund();
            self::fail('The commit failed.');
        } catch (RefundNotExecuted $refundNotExecuted) {
            self::assertSame('The commit is lost.', $refundNotExecuted->getPrevious()?->getMessage());
        }

        $this->entityManager = new EntityManager($this->connection, $this->entityManager->getConfiguration());
        $refund = $this->refunds()->finish($refundNotExecuted->refundId, 'owner', new DateTimeImmutable(self::AT));

        self::assertSame(RefundState::Executed, $refund->state());
        self::assertSame([$refund->id, $refund->id], $this->gateway->idempotencyKeys);
        self::assertSame([$refund->id], $this->stored());
    }

    public function testARefundTheProcessorDidNotTakeIsKeptGranted(): void
    {
        $this->gateway->failure = new RuntimeException('The processor does not answer.');

        try {
            $this->refund();
            self::fail('The processor failed.');
        } catch (RefundNotExecuted $refundNotExecuted) {
            self::assertSame($this->gateway->failure, $refundNotExecuted->getPrevious());
            self::assertSame(\sprintf('The refund %s is granted, but its execution failed: take it up again, never grant another.', $refundNotExecuted->refundId), $refundNotExecuted->getMessage());
        }

        self::assertSame([$refundNotExecuted->refundId], $this->stored());
        self::assertSame('granted', $this->entityManager->getConnection()->fetchOne('SELECT state FROM phil_commerce_refund'));
    }

    public function testARefundExecutedIsNotAskedAgain(): void
    {
        $refund = $this->refund();
        self::assertSame('owner', $refund->executedBy());
        self::assertSame($refund, $this->refunds()->finish($refund->id, 'someone-else', new DateTimeImmutable(self::AT)));

        self::assertSame('owner', $refund->executedBy());
        self::assertSame([$refund->id], $this->gateway->idempotencyKeys);
    }

    /**
     * Another process finished the refund since this one read it.
     */
    public function testTheRefundIsReadAgainBeforeItIsExecuted(): void
    {
        $granted = $this->granted();
        $this->entityManager->getConnection()->executeStatement("UPDATE phil_commerce_refund SET state = 'executed', version = version + 1");

        self::assertSame(RefundState::Executed, $this->refunds()->finish($granted->id, 'owner', new DateTimeImmutable(self::AT))->state());
        self::assertSame([], $this->gateway->idempotencyKeys);
    }

    public function testNothingIsDoneInsideATransaction(): void
    {
        $granted = $this->granted();
        $this->entityManager->beginTransaction();

        foreach ([$this->refund(...), fn (): Refund => $this->refunds()->finish($granted->id, 'owner', new DateTimeImmutable(self::AT))] as $call) {
            try {
                $call();
                self::fail('A transaction rolled back would lose the refund and its key.');
            } catch (LogicException $logicException) {
                self::assertStringContainsString('outside any transaction', $logicException->getMessage());
            }
        }

        $this->entityManager->rollback();
        self::assertSame([], $this->gateway->idempotencyKeys);
        self::assertSame([$granted->id], $this->stored());
    }

    public function testAnUnknownPaymentIsNotRefunded(): void
    {
        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The payment nope is not found');

        $this->refunds()->refund('nope', $this->cad(500), 'Goodwill', 'owner', new DateTimeImmutable(self::AT));
    }

    public function testAnUnknownRefundIsNotExecuted(): void
    {
        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The refund nope is not found');

        $this->refunds()->finish('nope', 'owner', new DateTimeImmutable(self::AT));
    }

    /**
     * MariaDB gives the lock up when another transaction committed meanwhile: nothing was asked yet.
     */
    public function testALockLostIsTakenAgainInANewTransaction(): void
    {
        $granted = $this->granted();
        $this->entityManager->clear();

        try {
            $this->refunds(RetriedTransaction::MAX_ATTEMPTS)->finish($granted->id, 'owner', new DateTimeImmutable(self::AT));
            self::fail('The lock is lost at each attempt.');
        } catch (LockLost $lockLost) {
            self::assertStringContainsString('the refund '.$granted->id, $lockLost->getMessage());
            self::assertSame([], $this->gateway->idempotencyKeys);
        }

        $this->entityManager = new EntityManager($this->connection, $this->entityManager->getConfiguration());

        self::assertSame(RefundState::Executed, $this->refunds(1)->finish($granted->id, 'owner', new DateTimeImmutable(self::AT))->state());
        self::assertSame([$granted->id], $this->gateway->idempotencyKeys);
    }

    private function refund(): Refund
    {
        return $this->refunds()->refund($this->paymentId, $this->cad(500), 'Goodwill', 'owner', new DateTimeImmutable(self::AT));
    }

    /**
     * @param int $lost how many times the lock is lost before it is taken
     */
    private function refunds(int $lost = 0): SingleStepRefunds
    {
        $entityManager = new class($this->entityManager, $lost) extends EntityManagerDecorator {
            public function __construct(EntityManagerInterface $wrapped, private int $lost)
            {
                parent::__construct($wrapped);
            }

            /** @return Query<mixed, mixed> */
            #[Override]
            public function createQuery(string $dql = ''): Query
            {
                if ($this->lost-- > 0) {
                    throw new DeadlockException(new class('Record has changed since last read', 1_020) extends Exception implements DriverException {
                        #[Override] public function getSQLState(): string
                        {
                            return 'HY000';
                        }
                    }, null);
                }

                return parent::createQuery($dql);
            }
        };

        return new SingleStepRefunds(new RetriedTransaction($this->entityManager), $this->twoSteps(), new DoctrinePaymentRepository($this->entityManager), $entityManager);
    }

    private function twoSteps(): Refunds
    {
        $payments = new DoctrinePaymentRepository($this->entityManager);

        return new Refunds(new DoctrineRefundRepository($this->entityManager), $payments, new Payments([$this->gateway], $payments), true, lock: new DoctrinePaymentLock($this->entityManager));
    }

    private function granted(): Refund
    {
        $payment = $this->entityManager->find(Payment::class, $this->paymentId);
        self::assertInstanceOf(Payment::class, $payment);

        return new RetriedTransaction($this->entityManager)->run(fn (): Refund => $this->twoSteps()->grant($payment, $this->cad(500), 'Goodwill', 'owner', new DateTimeImmutable(self::AT)));
    }

    private function failTheCommitThatFollowsTheGateway(): void
    {
        $this->entityManager->getEventManager()->addEventListener(Events::postFlush, new class($this->gateway) {
            private bool $failed = false;

            public function __construct(private readonly FakeGateway $gateway)
            {
            }

            public function postFlush(PostFlushEventArgs $event): void
            {
                if (!$this->failed && [] !== $this->gateway->idempotencyKeys) {
                    $this->failed = true;

                    throw new RuntimeException('The commit is lost.');
                }
            }
        });
    }

    /**
     * @return list<mixed> the identifiers of the refunds stored
     */
    private function stored(): array
    {
        return $this->entityManager->getConnection()->fetchFirstColumn('SELECT id FROM phil_commerce_refund');
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
