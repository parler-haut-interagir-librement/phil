<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Override;
use Phil\CommerceBundle\Domain\Exception\LockLost;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrinePaymentLock;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What MariaDB 11.8 answers to a locking read of rows changed since the snapshot; the servers' own answers are the
 * integration tests'.
 */
#[CoversClass(DoctrinePaymentLock::class)]
#[CoversClass(LockLost::class)]
final class DoctrinePaymentLockTest extends TestCase
{
    public function testARecordChangedSinceTheSnapshotIsALockLost(): void
    {
        $deadlock = new DeadlockException(new class('Record has changed since last read', 1_020) extends Exception implements DriverException {
            #[Override]
            public function getSQLState(): string
            {
                return 'HY000';
            }
        }, null);
        $connection = self::createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('createQuery')->willThrowException($deadlock);
        $payment = Payment::declareOffline(Order::open('2026-0001', Currency::of('CAD')), 'cheque', Money::of(4_000, Currency::of('CAD')), new DateTimeImmutable('2026-11-20'));

        try {
            new DoctrinePaymentLock($entityManager)->lockForRefund($payment);
            self::fail('The lock is lost.');
        } catch (LockLost $lockLost) {
            self::assertSame(\sprintf('The lock on the payment %s was lost to another transaction: run the operation again in a new one.', $payment->id), $lockLost->getMessage());
            self::assertSame($deadlock, $lockLost->getPrevious());
        }
    }
}
