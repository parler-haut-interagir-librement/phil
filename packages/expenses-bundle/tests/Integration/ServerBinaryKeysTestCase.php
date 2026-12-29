<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Claim\JournalKind;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Domain\Model\JournalEntry;
use Phil\ExpensesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository;
use Phil\Money\Currency;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the claims of `Ann`, `ann`, `ánn` and `Ann` followed by a space stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_expense_claim', 'phil_expense_journal']);
        $rows = $read();
        self::assertNotContains([], $rows);

        foreach (['version', 'receipt_changes'] as $column) {
            $connection->executeStatement('ALTER TABLE phil_expense_claim DROP COLUMN '.$column);
        }

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        // The columns added take the values a new claim has: 1 for the version, 0 for the changes of receipts.
        self::assertEquals($this->sorted($rows), $this->sorted($read()));

        $expenses = new DoctrineExpenseRepository($entityManager);

        foreach (['ann', 'ánn', 'Ann '] as $requester) {
            self::assertSame([], $expenses->ofRequester($requester), $requester);
        }

        $expenses->add($this->claim('018f0000-0000-7000-8000-00000000000b', 'ann'));
        $entityManager->flush();
        $entityManager->clear();

        self::assertSame(['018f0000-0000-7000-8000-00000000000a'], array_map(static fn (ExpenseClaim $claim): string => $claim->id, $expenses->ofRequester('Ann')));
        self::assertSame(['018f0000-0000-7000-8000-00000000000b'], array_map(static fn (ExpenseClaim $claim): string => $claim->id, $expenses->ofRequester('ann')));
    }

    /**
     * @param list<list<array<string, mixed>>> $tables
     *
     * @return list<list<array<string, mixed>>> each row by column name, wherever the migration added its columns
     */
    private function sorted(array $tables): array
    {
        return array_map(static fn (array $rows): array => array_map(static function (array $row): array {
            ksort($row);

            return $row;
        }, $rows), $tables);
    }

    private function claim(string $id, string $requester): ExpenseClaim
    {
        return ExpenseClaim::draft($id, ClaimKind::Reimbursement, $requester, 'Train', null, Currency::of('CAD'), $this->at('2026-12-01'));
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $entityManager->persist($this->claim('018f0000-0000-7000-8000-00000000000a', 'Ann'));
        $entityManager->persist(new JournalEntry('018f0000-0000-7000-8000-00000000000a', 1, JournalKind::Drafted, 'Ann', $this->at('2026-12-01')));

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
