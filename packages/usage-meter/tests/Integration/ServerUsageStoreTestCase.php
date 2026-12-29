<?php

declare(strict_types=1);

namespace Phil\UsageMeter\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\UsageMeter\Counter;
use Phil\UsageMeter\Dbal\DbalUsageStore;
use Phil\UsageMeter\Dbal\UsageSchemaListener;
use Phil\UsageMeter\Exception\InvalidUsage;
use Phil\UsageMeter\Increment;
use Phil\UsageMeter\Tests\Unit\UsageStoreTestCase;
use Phil\UsageMeter\UsageStore;

/**
 * Every promise of a store, on a real server read from the environment: the insert that ignores a conflict in that
 * server's dialect, the conditional increment, the refund under a row lock.
 */
abstract class ServerUsageStoreTestCase extends UsageStoreTestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
    }

    public function testARefundAndAnIncrementOfAnotherConnectionBothCount(): void
    {
        $store = $this->store();
        $store->add(new Counter('a', 'm', self::at(0), self::at(10)), 3, 5, 'k');

        $other = $this->connect();
        $other->beginTransaction();

        self::assertSame(Increment::Recorded, new DbalUsageStore($other)->add(new Counter('a', 'm', self::at(0), self::at(10)), 2, 5));

        $other->commit();
        $other->close();

        self::assertSame(3, $store->refund('a', 'm', 'k'));
        self::assertSame(2, $store->total('a', 'm', self::at(0), self::at(10)));
        self::assertSame(Increment::Recorded, $store->add(new Counter('a', 'm', self::at(0), self::at(10)), 3, 5));
    }

    /**
     * The tables of the version before kept the default collation, which folds case and accents on MySQL.
     */
    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->connection ??= $this->connect();
        $manager = $connection->createSchemaManager();
        $before = new DbalUsageStore(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]))->configureSchema(Schema::editor()->create());

        foreach ($before->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $manager->createTable($table);
        }

        $store = new DbalUsageStore($connection);

        foreach (['Ann', 'müller', 'bob '] as $subject) {
            $store->add(new Counter($subject, 'm', self::at(0), self::at(10)), 3, 5, 'k');
        }

        $rows = $this->rows($connection);
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new UsageSchemaListener($connection, $store)->postGenerateSchema($event);

        foreach ($event->getSchema()->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $this->rows($connection));

        foreach (['ann', 'Ánn', 'muller'] as $subject) {
            self::assertSame(0, $store->refund($subject, 'm', 'k'), $subject);
            self::assertSame(Increment::Recorded, $store->add(new Counter($subject, 'm', self::at(0), self::at(10)), 4, 5, 'k'), $subject);
            self::assertSame(Increment::Recorded, $store->add(new Counter($subject, 'm', self::at(0), self::at(10)), 1, 5, 'K'), $subject);
            self::assertSame(5, $store->total($subject, 'm', self::at(0), self::at(10)), $subject);
        }

        foreach (['Ann', 'müller', 'bob '] as $subject) {
            self::assertSame(3, $store->total($subject, 'm', self::at(0), self::at(10)), $subject);
        }
    }

    public function testASubjectThatDiffersByAFinalSpaceIsNeverCountedOnAnother(): void
    {
        $store = $this->store();
        $store->add(new Counter('ann', 'm', self::at(0), self::at(10)), 3, 5, 'k');

        $keepsOne = $this->connection?->getDatabasePlatform() instanceof AbstractMySQLPlatform;

        foreach ([['ann ', null], ['ann ', 'k'], ['ann', 'k ']] as [$subject, $key]) {
            try {
                $increment = $store->add(new Counter($subject, 'm', self::at(0), self::at(10)), 1, 5, $key);
                self::assertFalse($keepsOne);
                self::assertSame(Increment::Recorded, $increment);
            } catch (InvalidUsage) {
                self::assertTrue($keepsOne);
            }
        }

        self::assertSame($keepsOne ? 0 : 2, $store->total('ann ', 'm', self::at(0), self::at(10)));
        self::assertSame($keepsOne ? 3 : 4, $store->total('ann', 'm', self::at(0), self::at(10)));
        self::assertSame($keepsOne ? 0 : 2, $store->forget('ann '), 'Its counter and its key, never those of the other.');
        self::assertSame($keepsOne ? 3 : 4, $store->total('ann', 'm', self::at(0), self::at(10)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(Connection $connection): array
    {
        return [...$connection->fetchAllAssociative('SELECT * FROM '.DbalUsageStore::COUNTER_TABLE), ...$connection->fetchAllAssociative('SELECT * FROM '.DbalUsageStore::KEY_TABLE)];
    }

    #[Override]
    protected function store(): UsageStore
    {
        $connection = $this->connection ??= $this->connect();
        $store = new DbalUsageStore($connection);

        foreach ([DbalUsageStore::COUNTER_TABLE, DbalUsageStore::KEY_TABLE] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        $manager = $connection->createSchemaManager();
        $manager->migrateSchema($store->configureSchema($manager->introspectSchema()));

        return $store;
    }

    private function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
