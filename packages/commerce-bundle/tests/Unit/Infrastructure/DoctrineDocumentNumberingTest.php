<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Override;
use Phil\CommerceBundle\Domain\Receipt\DocumentKind;
use Phil\CommerceBundle\Domain\ValueObject\DocumentType;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineDocumentNumbering;
use Phil\CommerceBundle\Infrastructure\Doctrine\Entity\DocumentSequence;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DoctrineDocumentNumbering::class)]
final class DoctrineDocumentNumberingTest extends TestCase
{
    private const string TABLE = 'phil_commerce_document_sequence';

    private EntityManager $entityManager;

    private Connection $connection;

    private DoctrineDocumentNumbering $numbering;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([], true);
        $configuration->enableNativeLazyObjects(true);

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->entityManager = new EntityManager($this->connection, $configuration);
        new SchemaTool($this->entityManager)->createSchema([$this->entityManager->getClassMetadata(DocumentSequence::class)]);
        $this->numbering = new DoctrineDocumentNumbering($this->entityManager, ['credit_note' => 'CN-'], 8);
    }

    /**
     * Without a flush, and each series on its own.
     */
    public function testEachSeriesCountsOnItsOwn(): void
    {
        $invoice = DocumentType::of('invoice', 'INV-', 5);
        $note = fn (): string => $this->numbering->next(DocumentKind::CreditNote);

        self::assertSame('CN-00000001', $this->connection->transactional($note));
        self::assertSame('INV-00001', $this->connection->transactional(fn (): string => $this->numbering->nextIn($invoice)));
        self::assertSame('CN-00000002', $this->connection->transactional($note));
        self::assertSame('00000001', $this->connection->transactional(fn (): string => $this->numbering->next(DocumentKind::Receipt)), 'A kind without a prefix is numbered alone.');
        self::assertEquals(['credit_note' => 2, 'invoice' => 1, 'receipt' => 1], $this->connection->fetchAllKeyValue('SELECT series, last_number FROM '.self::TABLE.' ORDER BY series'));
    }

    public function testARolledBackNumberIsGivenBackByTheSameEntityManager(): void
    {
        $this->connection->transactional(fn (): string => $this->numbering->next(DocumentKind::CreditNote));

        try {
            $this->connection->transactional(function (): never {
                $this->numbering->next(DocumentKind::CreditNote);

                throw new RuntimeException('The printer jammed.');
            });
        } catch (RuntimeException) {
        }

        self::assertSame('CN-00000002', $this->connection->transactional(fn (): string => $this->numbering->next(DocumentKind::CreditNote)));
    }

    /**
     * Another transaction creates the series' row between the moment this one misses it and its own insert. The counter
     * comes back as a string, as a driver may give a BIGINT.
     */
    public function testARowCreatedMeanwhileIsCountedOn(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects($this->exactly(2))->method('executeStatement')->willReturnOnConsecutiveCalls(0, 1);
        $connection->expects($this->once())->method('transactional')->willThrowException(new UniqueConstraintViolationException(self::createStub(DriverException::class), null));
        $connection->method('fetchOne')->willReturn('2');

        self::assertSame('CN-00000002', $this->numberingOn($connection)->next(DocumentKind::CreditNote));
    }

    public function testACounterThatIsNotANumberIsRefused(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('executeStatement')->willReturn(1);
        $connection->method('fetchOne')->willReturn(false);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('The document series "credit_note" has no last number.');

        $this->numberingOn($connection)->next(DocumentKind::CreditNote);
    }

    /**
     * A database that ignores the insert fails with the series' name rather than with an error on a missing counter.
     */
    public function testASeriesWithoutARowOnceCreatedFails(): void
    {
        $this->connection->executeStatement('CREATE TRIGGER ignored BEFORE INSERT ON '.self::TABLE.' BEGIN SELECT RAISE(IGNORE); END');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('The document series "credit_note" has no row once created.');

        $this->connection->transactional(fn (): string => $this->numbering->next(DocumentKind::CreditNote));
    }

    public function testANumberIsRefusedOutsideATransaction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('A document number is taken inside a transaction');

        $this->numbering->next(DocumentKind::CreditNote);
    }

    private function numberingOn(Connection $connection): DoctrineDocumentNumbering
    {
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('getClassMetadata')->willReturn($this->entityManager->getClassMetadata(DocumentSequence::class));

        return new DoctrineDocumentNumbering($entityManager, ['credit_note' => 'CN-'], 8);
    }
}
