<?php

declare(strict_types=1);

namespace Phil\ReviewsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\ReviewsBundle\Infrastructure\Doctrine\ReviewTables;
use Phil\ReviewsBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\ReviewsBundle\Tests\Unit\Fixture\Store;
use PHPUnit\Framework\TestCase;

/**
 * The tables on a real server read from the environment.
 */
abstract class ServerReviewTablesTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    /**
     * A constraint would be read back as an index the bundle does not declare, and dropped by the next migration.
     */
    public function testTheNextMigrationHasNothingToDo(): void
    {
        $connection = $this->connection();
        $manager = $connection->createSchemaManager();

        foreach (ReviewTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            self::assertSame([], $connection->getDatabasePlatform()->getAlterTableSQL($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)), $name);
        }
    }

    /**
     * The listener of the version before gave no platform, so that its tables folded case and accents on MySQL.
     */
    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->connection();
        $manager = $connection->createSchemaManager();

        foreach (ReviewTables::configure(Schema::editor()->create())->getTables() as $table) {
            $manager->dropTable($table->getObjectName()->toString());
            $manager->createTable($table);
        }

        $store = new Store($connection);
        $store->reviews->write(Store::game(), Store::member('ada'), Store::content(4));
        $store->reviews->write(Store::game(), Store::member('müller'), Store::content(5));

        $rows = $connection->fetchAllAssociative('SELECT * FROM '.ReviewTables::REVIEW);
        self::assertCount(2, $rows);

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new SchemaListener($connection)->postGenerateSchema($event);

        foreach ($event->getSchema()->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $connection->fetchAllAssociative('SELECT * FROM '.ReviewTables::REVIEW));

        foreach (['Ada', 'adà', 'muller'] as $member) {
            self::assertNull($store->repository->of(Store::game(), Store::member($member)), $member);
            $store->reviews->write(Store::game(), Store::member($member), Store::content(3));
        }

        self::assertEqualsCanonicalizing(['ada', 'müller', 'Ada', 'adà', 'muller'], $connection->fetchFirstColumn('SELECT author FROM '.ReviewTables::REVIEW));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * The package's tables, created afresh: only those, since the server is shared with the tests of other packages.
     */
    private function connection(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $schema = ReviewTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform());

        foreach ($schema->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
        }

        $manager = $connection->createSchemaManager();

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }
}
