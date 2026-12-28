<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use Phil\CommerceBundle\Domain\Exception\RefundNotExecuted;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\Refund\RefundState;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Infrastructure\Doctrine\SingleStepRefunds;
use Phil\CommerceBundle\Tests\Functional\App\TestGateway;
use Phil\CommerceBundle\Tests\Functional\App\TestKernel;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * A refund in one step through the container, whose commit fails once the processor is asked: the money leaves under one
 * key.
 */
#[CoversClass(SingleStepRefunds::class)]
#[CoversClass(RefundNotExecuted::class)]
final class SingleStepRefundTest extends FunctionalTestCase
{
    private const string AT = '2026-11-20T10:00:00Z';

    private EntityManagerInterface $entityManager;

    private TestGateway $gateway;

    private string $paymentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $this->createSchema($this->entityManager);
        $this->gateway = $this->service(TestGateway::class, TestGateway::class);
        $payment = Payment::create(Order::open('2026-0001', Currency::of('CAD')), 'card', $this->cad(4_000), new DateTimeImmutable(self::AT));
        $payment->handOver(PaymentStart::of('pi_1'));
        $payment->apply(PaymentNotification::of('evt_1', 'pi_1', PaymentEvent::Captured, $this->cad(4_000)));

        $this->entityManager->persist($payment);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->paymentId = $payment->id;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel('test', true, TestKernel::RATES + ['refunds' => ['single_step' => true]]);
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

        $this->service('doctrine', ManagerRegistry::class)->resetManager();
        $refund = $this->refunds()->finish($refundNotExecuted->refundId, 'owner', new DateTimeImmutable(self::AT));

        self::assertSame(RefundState::Executed, $refund->state());
        self::assertSame([$refund->id, $refund->id], $this->gateway->refundKeys);
        self::assertSame([$refund->id], $this->stored());
    }

    private function refund(): Refund
    {
        return $this->refunds()->refund($this->paymentId, $this->cad(500), 'Goodwill', 'owner', new DateTimeImmutable(self::AT));
    }

    private function refunds(): SingleStepRefunds
    {
        return $this->service(SingleStepRefunds::class, SingleStepRefunds::class);
    }

    private function failTheCommitThatFollowsTheGateway(): void
    {
        $this->entityManager->getEventManager()->addEventListener(Events::postFlush, new class($this->gateway) {
            private bool $failed = false;

            public function __construct(private readonly TestGateway $gateway)
            {
            }

            public function postFlush(PostFlushEventArgs $event): void
            {
                if (!$this->failed && [] !== $this->gateway->refundKeys) {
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
