<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Domain\Exception\LockLost;
use Phil\CommerceBundle\Infrastructure\Doctrine\Entity\DocumentSequence;
use Phil\CommerceBundle\Infrastructure\Doctrine\RetriedTransaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RetriedTransaction::class)]
#[CoversClass(LockLost::class)]
final class RetriedTransactionTest extends TestCase
{
    private EntityManager $entityManager;

    private RetriedTransaction $transaction;

    private int $attempts = 0;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema([$this->entityManager->getClassMetadata(DocumentSequence::class)]);
        $this->transaction = new RetriedTransaction($this->entityManager);
    }

    public function testAnOperationIsFlushedCommittedAndAnswered(): void
    {
        self::assertSame('done', $this->transaction->run(function (): string {
            self::assertTrue($this->entityManager->getConnection()->isTransactionActive());
            $this->entityManager->persist(new DocumentSequence('receipt'));

            return 'done';
        }));

        self::assertFalse($this->entityManager->getConnection()->isTransactionActive());
        self::assertSame(['receipt'], $this->stored());
    }

    public function testALostLockRunsTheOperationAgainInANewTransaction(): void
    {
        $this->transaction->run(function (): void {
            $this->entityManager->getConnection()->insert('phil_commerce_document_sequence', ['series' => 'attempt-'.++$this->attempts, 'last_number' => 0]);

            if ($this->attempts < RetriedTransaction::MAX_ATTEMPTS) {
                throw $this->lost();
            }
        });

        self::assertSame(5, $this->attempts);
        self::assertSame(['attempt-5'], $this->stored(), 'What the lost attempts wrote is rolled back.');
        self::assertTrue($this->entityManager->isOpen());
    }

    public function testALockLostAtEveryAttemptIsGivenUp(): void
    {
        $lost = $this->lost();

        try {
            $this->transaction->run(function () use ($lost): void {
                // A loop without a bound ends here instead of never.
                if (++$this->attempts <= RetriedTransaction::MAX_ATTEMPTS) {
                    throw $lost;
                }
            });
        } catch (LockLost $lockLost) {
            self::assertSame($lost, $lockLost);
        }

        self::assertSame(5, $this->attempts);
        $this->assertGivenUp();
    }

    public function testAnotherExceptionIsNeverRetried(): void
    {
        try {
            $this->transaction->run(function (): void {
                if (1 === ++$this->attempts) {
                    throw new RuntimeException('The processor refunded, then its answer was lost.');
                }
            });
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The processor refunded, then its answer was lost.', $runtimeException->getMessage());
        }

        self::assertSame(1, $this->attempts);
        $this->assertGivenUp();
    }

    /**
     * The first of two refunds of one operation may already have moved money when the second one loses its lock.
     */
    public function testAnOperationThatAlreadyStoredSomethingIsNeverRunAgain(): void
    {
        try {
            $this->transaction->run(function (): never {
                ++$this->attempts;
                $this->entityManager->persist(new DocumentSequence('receipt'));

                throw $this->lost();
            });
        } catch (LockLost) {
        }

        self::assertSame(1, $this->attempts);
        $this->assertGivenUp();
        self::assertSame([], $this->stored());
    }

    public function testWhatWasPendingBeforeTheOperationDoesNotPreventAnotherAttempt(): void
    {
        $this->entityManager->persist(new DocumentSequence('receipt'));

        $this->transaction->run(function (): void {
            if (1 === ++$this->attempts) {
                throw $this->lost();
            }
        });

        self::assertSame(2, $this->attempts);
        self::assertSame(['receipt'], $this->stored());
    }

    public function testAnotherAttemptReadsAnewWhatTheLostOneReadAndNothingElse(): void
    {
        $this->entityManager->persist($kept = new DocumentSequence('kept'));
        $this->entityManager->flush();
        $this->entityManager->getConnection()->insert('phil_commerce_document_sequence', ['series' => 'read', 'last_number' => 0]);

        $read = [];
        $this->transaction->run(function () use (&$read, $kept): void {
            $read[] = $this->entityManager->find(DocumentSequence::class, 'read');
            self::assertSame($kept, $this->entityManager->find(DocumentSequence::class, 'kept'));

            if (1 === \count($read)) {
                throw $this->lost();
            }
        });

        self::assertCount(2, $read);
        self::assertInstanceOf(DocumentSequence::class, $read[1]);
        self::assertNotSame($read[0], $read[1]);
    }

    public function testInsideAnOpenTransactionAnOperationIsRunOnceInIt(): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        self::assertSame('done', $this->transaction->run(static fn (): string => 'done'));
        self::assertTrue($connection->isTransactionActive());

        try {
            $this->transaction->run(function (): never {
                ++$this->attempts;

                throw $this->lost();
            });
        } catch (LockLost) {
        }

        self::assertSame(1, $this->attempts);
        self::assertFalse($this->entityManager->isOpen());
    }

    private function assertGivenUp(): void
    {
        self::assertFalse($this->entityManager->isOpen());
        self::assertFalse($this->entityManager->getConnection()->isTransactionActive());
    }

    private function lost(): LockLost
    {
        return LockLost::on('the payment 1', new RuntimeException('Record has changed since last read'));
    }

    /**
     * @return list<mixed>
     */
    private function stored(): array
    {
        return $this->entityManager->getConnection()->fetchFirstColumn('SELECT series FROM phil_commerce_document_sequence ORDER BY series');
    }
}
