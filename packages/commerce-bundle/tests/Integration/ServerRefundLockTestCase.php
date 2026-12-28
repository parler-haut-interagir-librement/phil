<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Domain\Refund\RefundState;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrinePaymentRepository;
use Phil\CommerceBundle\Infrastructure\Doctrine\RetriedTransaction;
use Phil\CommerceBundle\Infrastructure\Doctrine\SingleStepRefunds;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Two clerks grant a refund of the same payment of 40.00 CAD at once, on a real server read from the environment: the
 * second one, in a process of its own, waits for the first one's lock, then counts what the first one granted.
 */
abstract class ServerRefundLockTestCase extends TestCase
{
    private ?EntityManager $entityManager = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    /**
     * @return iterable<string, array{int, int, string, int, bool}>
     */
    public static function grants(): iterable
    {
        yield 'together more than the payment' => [3_000, 2_000, 'refused', 3_000, false];
        yield 'together at most the payment' => [1_000, 3_000, 'granted', 4_000, false];
        yield 'executed at once, together more than the payment' => [3_000, 2_000, 'refused', 3_000, true];
        yield 'executed at once, together at most the payment' => [1_000, 3_000, 'granted', 4_000, true];
    }

    #[DataProvider('grants')]
    public function testTheSecondGrantWaitsForTheFirstAndCountsIt(int $first, int $second, string $outcome, int $granted, bool $executed): void
    {
        $url = $this->url();
        $entityManager = RefundLockStage::entityManager($url);
        $this->entityManager = $entityManager;

        if ($executed && !$entityManager->getConnection()->getDatabasePlatform() instanceof MariaDBPlatform) {
            // The lock is not lost there: it finds the payment the first clerk refunded, which the second one reads again.
            [$outcome, $granted] = ['stale', $first];
        }

        $paymentId = $this->paidPayment($entityManager);

        $entityManager->beginTransaction();
        $payment = $entityManager->find(Payment::class, $paymentId);
        self::assertInstanceOf(Payment::class, $payment);

        $refunds = RefundLockStage::refunds($entityManager);
        $at = new DateTimeImmutable('2026-11-20 10:00:00');
        $refund = $refunds->grant($payment, Money::of($first, Currency::of('CAD')), 'First clerk', 'clerk-1', $at);

        if ($executed) {
            $refunds->execute($refund, 'clerk-1', $at);
        }

        $entityManager->flush();

        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $clerk = new Process([$php, __DIR__.'/grant-refund.php', $url, $paymentId, (string) $second, $executed ? '1' : '0']);
        $clerk->start();
        $clerk->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));

        // The second clerk has read the payment and asked for its lock: it waits while the first one holds it.
        usleep(400_000);
        self::assertTrue($clerk->isRunning(), 'The second grant waits for the lock of the first one. '.$clerk->getErrorOutput());

        $entityManager->commit();
        $clerk->wait();

        self::assertTrue($clerk->isSuccessful(), $clerk->getErrorOutput());
        self::assertSame("ready\n".$outcome, trim($clerk->getOutput()));
        $sum = $entityManager->getConnection()->fetchOne('SELECT SUM(amount) FROM phil_commerce_refund WHERE payment_id = ?', [$paymentId]);
        self::assertIsNumeric($sum);
        self::assertSame($granted, (int) $sum);
        self::assertEquals($executed ? $granted : 0, $entityManager->getConnection()->fetchOne('SELECT refunded FROM phil_commerce_payment WHERE id = ?', [$paymentId]));
    }

    public function testARefundInOneStepIsExecutedOnceOnAServer(): void
    {
        $entityManager = RefundLockStage::entityManager($this->url());
        $this->entityManager = $entityManager;
        $paymentId = $this->paidPayment($entityManager);
        $refunds = new SingleStepRefunds(new RetriedTransaction($entityManager), RefundLockStage::refunds($entityManager), new DoctrinePaymentRepository($entityManager), $entityManager);
        $at = new DateTimeImmutable('2026-11-20 10:00:00');

        $refund = $refunds->refund($paymentId, Money::of(1_000, Currency::of('CAD')), 'Goodwill', 'owner', $at);
        $entityManager->clear();

        self::assertSame(RefundState::Executed, $refunds->finish($refund->id, 'owner', $at)->state());
        self::assertEquals(1_000, $entityManager->getConnection()->fetchOne('SELECT refunded FROM phil_commerce_payment WHERE id = ?', [$paymentId]));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->entityManager?->getConnection()->close();
        $this->entityManager = null;
    }

    private function url(): string
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return $url;
    }

    /**
     * The tables of the payments and the refunds, created afresh — only those, since the server is shared with the tests
     * of other packages —, and a payment of 40.00 CAD received.
     */
    private function paidPayment(EntityManager $entityManager): string
    {
        $schema = new SchemaTool($entityManager)->getSchemaFromMetadata([$entityManager->getClassMetadata(Payment::class), $entityManager->getClassMetadata(Refund::class)]);
        $connection = $entityManager->getConnection();
        $manager = $connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
        }

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }

        $payment = Payment::declareOffline(Order::open('2026-0001', Currency::of('CAD')), 'cheque', Money::of(4_000, Currency::of('CAD')), new DateTimeImmutable('2026-11-20 09:00:00'));
        $payment->confirmReceived();

        $entityManager->persist($payment);
        $entityManager->flush();
        $entityManager->clear();

        return $payment->id;
    }
}
