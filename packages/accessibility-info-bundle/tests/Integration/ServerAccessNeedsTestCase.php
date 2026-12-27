<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoSchemaListener;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoTables;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\DbalAccessNeedsStore;
use PHPUnit\Framework\TestCase;

/**
 * The sealed access needs on a real server read from the environment.
 */
abstract class ServerAccessNeedsTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->connectionOfTheVersionBefore();
        $needs = new DbalAccessNeedsStore($connection);
        $salon = InfoKey::of('salon');
        $needs->put($salon, 'Ann', 'sealed-Ann');
        $needs->put($salon, 'müller', 'sealed-müller');
        $needs->put($salon, 'bob ', 'sealed-bob-space');

        $this->migrate($connection);

        self::assertEquals(['Ann' => 'sealed-Ann', 'müller' => 'sealed-müller', 'bob ' => 'sealed-bob-space'], $needs->all($salon));

        foreach (['ann', 'Ánn', 'muller'] as $participant) {
            self::assertNull($needs->get($salon, $participant), $participant);
            $needs->remove($salon, $participant);
            $needs->put($salon, $participant, 'sealed-'.$participant);
        }

        foreach (['Ann', 'ann', 'Ánn', 'müller', 'muller'] as $participant) {
            self::assertSame('sealed-'.$participant, $needs->get($salon, $participant), $participant);
            self::assertSame(['salon' => 'sealed-'.$participant], $needs->ofParticipant($participant), $participant);
        }

        self::assertCount(6, $needs->all($salon));
    }

    public function testTheNeedsOfAParticipantWhoDiffersByAFinalSpaceAreNeverReplaced(): void
    {
        $connection = $this->connectionOfTheVersionBefore();
        $this->migrate($connection);
        $needs = new DbalAccessNeedsStore($connection);
        $salon = InfoKey::of('salon');
        $needs->put($salon, 'Ann', 'sealed-Ann');

        self::assertNull($needs->get($salon, 'Ann '));
        self::assertSame([], $needs->ofParticipant('Ann '));
        $needs->remove($salon, 'Ann ');

        try {
            $needs->put($salon, 'Ann ', 'sealed-other');
            self::assertNotInstanceOf(AbstractMySQLPlatform::class, $connection->getDatabasePlatform());
            self::assertSame('sealed-other', $needs->get($salon, 'Ann '));
        } catch (UniqueConstraintViolationException) {
            // utf8mb4_bin holds one of the two: the second is refused.
            self::assertInstanceOf(AbstractMySQLPlatform::class, $connection->getDatabasePlatform());
        }

        self::assertSame('sealed-Ann', $needs->get($salon, 'Ann'));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Brings the tables to those the listener declares, as `doctrine:migrations:diff` does, and checks that the next
     * diff is empty.
     */
    private function migrate(Connection $connection): void
    {
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new AccessibilityInfoSchemaListener($connection)->postGenerateSchema($event);
        $manager = $connection->createSchemaManager();

        foreach ($event->getSchema()->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }
    }

    /**
     * The tables of the version before, whose listener gave no platform: they fold case and accents on MySQL. Only the
     * package's own, since the server is shared with the tests of other packages.
     */
    private function connectionOfTheVersionBefore(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $this->connection = $connection;
        $manager = $connection->createSchemaManager();

        foreach (AccessibilityInfoTables::configure(Schema::editor()->create())->getTables() as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
            $manager->createTable($table);
        }

        return $connection;
    }
}
