<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\TermsBundle\Domain\AcceptanceChannel;
use Phil\TermsBundle\Domain\ValueObject\Acceptance;
use Phil\TermsBundle\Infrastructure\Doctrine\DbalAcceptances;
use Phil\TermsBundle\Infrastructure\Doctrine\DbalReminderLog;
use Phil\TermsBundle\Infrastructure\Doctrine\TermsSchemaListener;
use Phil\TermsBundle\Infrastructure\Doctrine\TermsTables;
use PHPUnit\Framework\TestCase;

/**
 * The tables on a real server read from the environment: an acceptance by `Ann` is never one by `ann`, `ANN` or `ánn`.
 */
abstract class ServerTermsTablesCollationTestCase extends TestCase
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
            ['policy' => 'terms', 'version' => 1, 'accepted_at' => '2026-11-17 10:00:00', 'channel' => 'web', 'member' => 'Ann'],
            ['policy' => 'terms', 'version' => 1, 'accepted_at' => '2026-11-17 10:00:00', 'channel' => 'web', 'member' => 'ann'],
            ['policy' => 'terms', 'version' => 1, 'accepted_at' => '2026-11-17 10:00:00', 'channel' => 'web', 'member' => 'ANN'],
            ['policy' => 'terms', 'version' => 1, 'accepted_at' => '2026-11-17 10:00:00', 'channel' => 'web', 'member' => 'ánn'],
        ] as $row) {
            $connection->insert(TermsTables::ACCEPTANCES, $row);
        }

        foreach (['Ann', 'ann', 'ANN', 'ánn'] as $value) {
            self::assertSame([$value], $connection->fetchFirstColumn('SELECT member FROM '.TermsTables::ACCEPTANCES.' WHERE member = ?', [$value]), $value);
        }
    }

    /**
     * The listener of the version before gave no platform, so that its tables folded case and accents on MySQL.
     */
    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->connection();
        $manager = $connection->createSchemaManager();

        foreach (TermsTables::configure(Schema::editor()->create())->getTables() as $table) {
            $manager->dropTable($table->getObjectName()->toString());
            $manager->createTable($table);
        }

        $reminders = new DbalReminderLog($connection);
        self::assertSame(['ada', 'müller'], $reminders->claim('terms', 1, ['ada', 'müller'], '2026-12-01'));

        $rows = $connection->fetchAllAssociative('SELECT * FROM '.TermsTables::REMINDERS);
        self::assertCount(2, $rows);

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new TermsSchemaListener($connection)->postGenerateSchema($event);

        foreach ($event->getSchema()->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $connection->fetchAllAssociative('SELECT * FROM '.TermsTables::REMINDERS));

        self::assertSame(['Ada', 'adà', 'muller'], $reminders->claim('terms', 1, ['ada', 'Ada', 'adà', 'muller', 'müller'], '2026-12-01'));
        self::assertSame(1, $reminders->erase('Ada'));
    }

    /**
     * `utf8mb4_bin` ignores the spaces that end a text; no acceptance is ever kept for a member who ends with one.
     */
    public function testAMemberWhoDiffersByAFinalSpaceIsNeverTakenForAnother(): void
    {
        $connection = $this->connection();
        $acceptances = new DbalAcceptances($connection);
        $reminders = new DbalReminderLog($connection);
        $acceptances->append(new Acceptance('ann', 'terms', 1, new DateTimeImmutable('2026-12-01 10:00 UTC'), AcceptanceChannel::Form));
        self::assertSame(['ann'], $reminders->claim('terms', 1, ['ann'], '2026-12-01'));

        self::assertSame([], $acceptances->compliant('terms', ['ann '], 1));
        self::assertSame(['ann'], $acceptances->compliant('terms', ['ann ', 'ann'], 1));
        self::assertSame([], $acceptances->ofMember('ann '));
        self::assertSame(0, $acceptances->erase('ann '));
        $reminders->release('terms', 1, ['ann '], '2026-12-01');
        self::assertSame(0, $reminders->erase('ann '));

        self::assertCount(1, $acceptances->ofMember('ann'));
        self::assertSame([], $reminders->claim('terms', 1, ['ann'], '2026-12-01'));
        $reminders->release('terms', 1, ['ann'], '2026-12-01');
        self::assertSame(['ann'], $reminders->claim('terms', 1, ['ann'], '2026-12-01'));
        self::assertSame(1, $reminders->erase('ann'));
        self::assertSame(1, $acceptances->erase('ann'));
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
        $schema = TermsTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform());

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
