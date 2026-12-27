<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Infrastructure\Doctrine\DbalSandboxRepository;
use Phil\ModerationBundle\Infrastructure\Doctrine\ModerationSchemaListener;
use Phil\ModerationBundle\Infrastructure\Doctrine\ModerationTables;
use PHPUnit\Framework\TestCase;

/**
 * The tables on a real server read from the environment: the members `Ann`, `ann`, `ANN` and `ánn` leave the sandbox apart.
 */
abstract class ServerModerationTablesCollationTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testKeysThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $connection = $this->connection();

        foreach ([
            ['cleared_at' => '2026-11-17 10:00:00', 'member' => 'Ann'],
            ['cleared_at' => '2026-11-17 10:00:00', 'member' => 'ann'],
            ['cleared_at' => '2026-11-17 10:00:00', 'member' => 'ANN'],
            ['cleared_at' => '2026-11-17 10:00:00', 'member' => 'ánn'],
        ] as $row) {
            $connection->insert(ModerationTables::SANDBOX, $row);
        }

        foreach (['Ann', 'ann', 'ANN', 'ánn'] as $value) {
            self::assertSame([$value], $connection->fetchFirstColumn('SELECT member FROM '.ModerationTables::SANDBOX.' WHERE member = ?', [$value]), $value);
        }
    }

    /**
     * A constraint would be read back as an index the bundle does not declare, and dropped by the next migration.
     */
    public function testTheNextMigrationHasNothingToDo(): void
    {
        $connection = $this->connection();
        $manager = $connection->createSchemaManager();

        foreach (ModerationTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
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

        foreach (ModerationTables::configure(Schema::editor()->create())->getTables() as $table) {
            $manager->dropTable($table->getObjectName()->toString());
            $manager->createTable($table);
        }

        $at = new DateTimeImmutable('2026-12-01 10:00:00 UTC');
        $sandbox = new DbalSandboxRepository($connection);
        $sandbox->clear(MemberId::of('ada'), $at);
        $sandbox->clear(MemberId::of('müller'), $at);

        $rows = $connection->fetchAllAssociative('SELECT * FROM '.ModerationTables::SANDBOX);
        self::assertCount(2, $rows);

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new ModerationSchemaListener($connection)->postGenerateSchema($event);

        foreach ($event->getSchema()->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $connection->fetchAllAssociative('SELECT * FROM '.ModerationTables::SANDBOX));

        foreach (['Ada', 'adà', 'muller'] as $member) {
            self::assertNull($sandbox->clearedAt(MemberId::of($member)), $member);
        }

        $sandbox->clear(MemberId::of('Ada'), $at);
        self::assertTrue($sandbox->forget(MemberId::of('Ada')));
        self::assertEquals($at, $sandbox->clearedAt(MemberId::of('ada')));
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
    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $schema = ModerationTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform());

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
