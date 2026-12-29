<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\SchemaTool;
use Exception;
use LogicException;
use Override;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Exception\ChargeNotConfirmed;
use Phil\CommerceBundle\Domain\Exception\ChargeRefused;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrinePaymentRepository;
use Phil\CommerceBundle\Infrastructure\Doctrine\OffSessionCharges;
use Phil\CommerceBundle\Infrastructure\Doctrine\RetriedTransaction;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\AdjustmentsType;
use Phil\CommerceBundle\Infrastructure\Doctrine\Type\OrderLinesType;
use Phil\CommerceBundle\Infrastructure\Http\PaymentWebhookController;
use Phil\CommerceBundle\Tests\Unit\Support\LedgerGateway;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;

/**
 * A charge without the buyer with a failure at each step: the processor takes the money once.
 */
#[CoversClass(OffSessionCharges::class)]
#[CoversClass(ChargeNotConfirmed::class)]
#[CoversClass(ChargeRefused::class)]
#[CoversClass(Payments::class)]
#[CoversClass(Payment::class)]
final class OffSessionChargesTest extends TestCase
{
    private const string AT = '2026-12-29T10:00:00Z';

    private LedgerGateway $processor;

    private Connection $connection;

    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        $types = $configuration->getTypeProvider();
        self::assertInstanceOf(TypeRegistry::class, $types);

        foreach ([OrderLinesType::NAME => OrderLinesType::class, AdjustmentsType::NAME => AdjustmentsType::class] as $name => $type) {
            if (!$types->has($name)) {
                $types->register($name, $type);
            }
        }

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->entityManager = new EntityManager($this->connection, $configuration);
        new SchemaTool($this->entityManager)->createSchema([$this->entityManager->getClassMetadata(Order::class), $this->entityManager->getClassMetadata(Payment::class)]);
        $this->processor = new LedgerGateway();
        $this->processor->ledger = (string) tempnam(sys_get_temp_dir(), 'ledger');

        $order = Order::open('2026-0001', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $this->cad(1_000), 'goods'), 1, $this->cad(1_000));
        $order->place(new DateTimeImmutable(self::AT));

        $this->entityManager->persist($order);
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    protected function tearDown(): void
    {
        unlink($this->processor->ledger);
    }

    public function testAChargeIsStoredThenAskedAndForgetsTheSavedMethod(): void
    {
        $payment = $this->charge(amount: 400);

        self::assertSame(PaymentState::Processing, $payment->state());
        self::assertSame([$payment->id], $this->processor->debits());
        self::assertSame(
            [['state' => 'processing', 'charge_key' => 'balance', 'external_reference' => 'dd_'.$payment->id, 'saved_customer' => null, 'saved_method' => null]],
            $this->stored(),
        );
        self::assertSame([], $this->charges()->awaiting());
    }

    public function testTheSameKeyGivesBackTheChargeItNamed(): void
    {
        $first = $this->charge(amount: 400);
        $this->entityManager->clear();

        self::assertSame($first->id, $this->charge(amount: 400)->id);
        self::assertCount(1, $this->processor->debits());

        self::assertNotSame($first->id, $this->charge('instalment-2', 400)->id);
        self::assertCount(2, $this->processor->debits());
    }

    /**
     * @return iterable<string, array{string, int, bool}>
     */
    public static function failures(): iterable
    {
        foreach (['under the same key' => false, 'once the processor forgot its keys' => true] as $when => $forgotten) {
            yield 'the answer is lost, '.$when => ['lost', 1, $forgotten];
            yield 'the processor was never reached, '.$when => ['unreachable', 0, $forgotten];
        }
    }

    #[DataProvider('failures')]
    public function testAFailureIsTakenUpByTheSameCall(string $outcome, int $debits, bool $forgotten): void
    {
        $failure = $this->chargeAndFail($outcome);
        self::assertCount($debits, $this->processor->debits());
        self::assertSame([$failure->paymentId], $this->charges()->awaiting());
        self::assertSame(['cus_1', 'pm_1'], [$this->stored()[0]['saved_customer'], $this->stored()[0]['saved_method']]);

        $this->processor->forgetsKeys = $forgotten;
        $payment = $this->charge();

        self::assertSame($failure->paymentId, $payment->id);
        self::assertSame(PaymentState::Processing, $payment->state());
        self::assertSame([$payment->id], $this->processor->debits());
        self::assertCount(1, $this->stored());
    }

    #[DataProvider('failures')]
    public function testAFailureIsTakenUpByFinish(string $outcome, int $debits, bool $forgotten): void
    {
        $failure = $this->chargeAndFail($outcome);
        $this->processor->forgetsKeys = $forgotten;

        self::assertSame(PaymentState::Processing, $this->charges()->finish($failure->paymentId)->state());
        self::assertSame(PaymentState::Processing, $this->charges()->finish($failure->paymentId)->state());
        self::assertSame([$failure->paymentId], $this->processor->debits());
    }

    public function testACommitThatFailsOnceTheProcessorIsAskedIsTakenUp(): void
    {
        $this->entityManager->getEventManager()->addEventListener(Events::postFlush, new class($this->processor) {
            private bool $failed = false;

            public function __construct(private readonly LedgerGateway $processor)
            {
            }

            public function postFlush(PostFlushEventArgs $event): void
            {
                if (!$this->failed && [] !== $this->processor->debits()) {
                    $this->failed = true;

                    throw new RuntimeException('The commit is lost.');
                }
            }
        });

        try {
            $this->charge();
            self::fail('The commit failed.');
        } catch (ChargeNotConfirmed $chargeNotConfirmed) {
            self::assertSame('The commit is lost.', $chargeNotConfirmed->getPrevious()?->getMessage());
        }

        $this->entityManager = new EntityManager($this->connection, $this->entityManager->getConfiguration());
        $this->processor->forgetsKeys = true;

        self::assertSame($chargeNotConfirmed->paymentId, $this->charge()->id);
        self::assertSame([$chargeNotConfirmed->paymentId], $this->processor->debits());
    }

    /**
     * The notification names the payment by the identifier the processor repeats, since its reference was never stored.
     */
    public function testTheNotificationOfAChargeWhoseAnswerWasLostCompletesIt(): void
    {
        $failure = $this->chargeAndFail('lost');
        $response = new PaymentWebhookController($this->payments(), $this->entityManager)(Request::create('/', 'POST', content: $failure->paymentId), 'sepa_debit');

        self::assertSame(204, $response->getStatusCode());
        self::assertSame(['completed', 'dd_'.$failure->paymentId, null], [$this->stored()[0]['state'], $this->stored()[0]['external_reference'], $this->stored()[0]['saved_customer']]);

        $this->entityManager->clear();
        self::assertSame(PaymentState::Completed, $this->charge()->state());
        self::assertCount(1, $this->processor->debits());
    }

    public function testAChargeTheProcessorRefusesFailsAtOnceAndFreesItsShare(): void
    {
        $this->processor->next = 'refused';

        self::assertSame(PaymentState::Failed, $this->charge()->state());
        self::assertSame(PaymentState::Failed, $this->charge()->state(), 'The same key does not charge again.');
        self::assertSame([], $this->processor->debits());
        self::assertSame([], $this->charges()->awaiting());
        self::assertSame(PaymentState::Processing, $this->charge('second-try')->state());
    }

    public function testAnOrderCancelledSinceIsNotCharged(): void
    {
        $failure = $this->chargeAndFail('unreachable');
        $this->cancel();

        self::assertSame(PaymentState::Failed, $this->charges()->finish($failure->paymentId)->state());
        self::assertSame([], $this->processor->debits());
    }

    public function testAnOrderCancelledSinceKeepsTheChargeThatTookTheMoney(): void
    {
        $failure = $this->chargeAndFail('lost');
        $this->cancel();

        self::assertSame(PaymentState::Processing, $this->charges()->finish($failure->paymentId)->state());
        self::assertCount(1, $this->processor->debits());
    }

    public function testAnOrderChangedSinceItWasReadIsNotCharged(): void
    {
        $this->entityManager->find(Order::class, '2026-0001');
        $this->entityManager->getConnection()->executeStatement('UPDATE phil_commerce_order SET version = version + 1');

        try {
            $this->charge();
            self::fail('The order was charged.');
        } catch (OptimisticLockException $optimisticLockException) {
            self::assertSame('The optimistic lock failed, version 1 was expected, but is actually 2', $optimisticLockException->getMessage());
        }

        self::assertSame([], $this->stored());
        self::assertSame([], $this->processor->debits());
    }

    public function testNothingIsChargedInsideATransaction(): void
    {
        $this->entityManager->beginTransaction();

        foreach ([fn (): Payment => $this->charge(), fn (): Payment => $this->charges()->finish('x')] as $call) {
            try {
                $call();
                self::fail('The charge ran inside a transaction.');
            } catch (LogicException $logicException) {
                self::assertStringContainsString('outside any transaction', $logicException->getMessage());
            }
        }

        $this->entityManager->rollback();
        self::assertSame([], $this->processor->debits());
    }

    public function testALockLostIsTakenAgainInANewTransaction(): void
    {
        $payment = $this->charges(lost: 2)->charge('2026-0001', $this->saved(), 'balance', new DateTimeImmutable(self::AT));

        self::assertSame(PaymentState::Processing, $payment->state());
        self::assertSame([$payment->id], $this->processor->debits());
    }

    /**
     * Another process stored the outcome while the entity manager held the payment as it was.
     */
    public function testThePaymentIsReadAgainBeforeItIsCharged(): void
    {
        $failure = $this->chargeAndFail('unreachable');
        self::assertSame(PaymentState::New, $this->entityManager->find(Payment::class, $failure->paymentId)?->state());
        $this->connection->executeStatement("UPDATE phil_commerce_payment SET state = 'completed', version = version + 1");

        self::assertSame(PaymentState::Completed, $this->charges()->finish($failure->paymentId)->state());
        self::assertSame([], $this->processor->debits());
    }

    public function testTheMessageNamesThePayment(): void
    {
        $failure = $this->chargeAndFail('unreachable');

        self::assertSame(\sprintf('The outcome of the charge of the payment %s is unknown: take it up again, never charge under another key.', $failure->paymentId), $failure->getMessage());
        self::assertSame('The processor is unreachable.', $failure->getPrevious()?->getMessage());
    }

    public function testAnUnknownOrderIsRefused(): void
    {
        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The order 9 is not found: nothing is charged.');

        $this->charges()->charge('9', $this->saved(), 'balance', new DateTimeImmutable(self::AT));
    }

    public function testAnOrderDeletedSinceItWasReadIsNotCharged(): void
    {
        self::assertNotNull($this->entityManager->find(Order::class, '2026-0001'));
        $this->connection->executeStatement('DELETE FROM phil_commerce_order');

        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The order 2026-0001 is not found: nothing is charged.');

        $this->charge();
    }

    public function testAChargeWhoseOrderWasDeletedIsNotTakenUp(): void
    {
        $failure = $this->chargeAndFail('unreachable');
        $this->connection->executeStatement('DELETE FROM phil_commerce_order');

        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The order 2026-0001 is not found: nothing is charged.');

        $this->charges()->finish($failure->paymentId);
    }

    public function testAnUnknownPaymentIsRefused(): void
    {
        $this->expectException(PaymentRefused::class);
        $this->expectExceptionMessageIsOrContains('The payment 9 is not found: nothing is charged.');

        $this->charges()->finish('9');
    }

    public function testTheAwaitingChargesComeOldestFirstUpToTheLimit(): void
    {
        $first = $this->chargeAndFail('unreachable', 'instalment-1', 400, '2026-12-29T11:00:00Z')->paymentId;
        $second = $this->chargeAndFail('unreachable', 'instalment-2', 400, '2026-12-29T10:00:00Z')->paymentId;

        self::assertSame([$second, $first], $this->charges()->awaiting());
        self::assertSame([$second], $this->charges()->awaiting(1));
    }

    private function charge(string $key = 'balance', ?int $amount = null, string $at = self::AT): Payment
    {
        return $this->charges()->charge('2026-0001', $this->saved(), $key, new DateTimeImmutable($at), null === $amount ? null : $this->cad($amount));
    }

    private function chargeAndFail(string $outcome, string $key = 'balance', ?int $amount = null, string $at = self::AT): ChargeNotConfirmed
    {
        $this->processor->next = $outcome;

        try {
            $this->charge($key, $amount, $at);
        } catch (ChargeNotConfirmed $chargeNotConfirmed) {
            $this->entityManager = new EntityManager($this->connection, $this->entityManager->getConfiguration());

            return $chargeNotConfirmed;
        }

        self::fail('The charge was confirmed.');
    }

    private function cancel(): void
    {
        $this->entityManager->getConnection()->executeStatement("UPDATE phil_commerce_order SET state = 'cancelled'");
        $this->entityManager->clear();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function stored(): array
    {
        return $this->entityManager->getConnection()->fetchAllAssociative('SELECT state, charge_key, external_reference, saved_customer, saved_method FROM phil_commerce_payment ORDER BY id');
    }

    private function charges(int $lost = 0): OffSessionCharges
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
                if (0 < $this->lost--) {
                    throw new DeadlockException(new class('Record has changed since last read') extends Exception implements DriverException {
                        #[Override] public function getSQLState(): string
                        {
                            return 'HY000';
                        }
                    }, null);
                }

                return parent::createQuery($dql);
            }
        };

        return new OffSessionCharges(new RetriedTransaction($this->entityManager), $this->payments(), $entityManager);
    }

    private function payments(): Payments
    {
        return new Payments([$this->processor], new DoctrinePaymentRepository($this->entityManager));
    }

    private function saved(): SavedPaymentMethod
    {
        return SavedPaymentMethod::of('sepa_debit', 'cus_1', 'pm_1');
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
