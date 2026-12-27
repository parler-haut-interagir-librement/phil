<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Domain\Receipt\DocumentKind;
use Phil\CommerceBundle\Infrastructure\Doctrine\DoctrineDocumentNumbering;
use Phil\CommerceBundle\Infrastructure\Doctrine\Entity\DocumentSequence;
use PHPUnit\Framework\TestCase;

/**
 * Two transactions number a document of the same series at once, on a real server read from the environment, without
 * flushing their entity managers.
 */
abstract class ServerDocumentNumberingTestCase extends TestCase
{
    /** @var list<Connection> */
    private array $connections = [];

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    /**
     * The statement that makes a connection give up on a lock after a second.
     */
    abstract protected function impatience(): string;

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->connections as $connection) {
            $connection->close();
        }

        $this->connections = [];
    }

    public function testASecondIssueWaitsForTheLockOfTheFirst(): void
    {
        $first = $this->entityManager();
        $second = $this->entityManager();
        $this->createTable($first);
        $take = static fn (EntityManager $entityManager): string => new DoctrineDocumentNumbering($entityManager, [], 1)->next(DocumentKind::Receipt);

        self::assertSame('1', $first->getConnection()->transactional(static fn (): string => $take($first)));

        $first->getConnection()->beginTransaction();
        self::assertSame('2', $take($first));
        $second->getConnection()->executeStatement($this->impatience());

        try {
            $second->getConnection()->transactional(static fn (): string => $take($second));
            self::fail('A number was taken while another transaction held the series.');
        } catch (DriverException) {
        }

        $first->getConnection()->commit();

        self::assertSame('3', $second->getConnection()->transactional(static fn (): string => $take($second)));

        $first->getConnection()->beginTransaction();
        self::assertSame('4', $take($first));
        $first->getConnection()->rollBack();

        self::assertSame('4', $second->getConnection()->transactional(static fn (): string => $take($second)), 'A number rolled back is given again.');
    }

    private function entityManager(): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $entityManager = RefundLockStage::entityManager($url);
        $this->connections[] = $entityManager->getConnection();

        return $entityManager;
    }

    /**
     * Only this table is created afresh: the server is shared with the tests of other packages.
     */
    private function createTable(EntityManager $entityManager): void
    {
        $connection = $entityManager->getConnection();

        foreach (new SchemaTool($entityManager)->getSchemaFromMetadata([$entityManager->getClassMetadata(DocumentSequence::class)])->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $connection->createSchemaManager()->createTable($table);
        }
    }
}
