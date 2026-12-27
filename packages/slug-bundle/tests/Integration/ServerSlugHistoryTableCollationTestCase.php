<?php

declare(strict_types=1);

namespace Phil\SlugBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\Slug\Slug;
use Phil\SlugBundle\Infrastructure\Doctrine\DoctrineSlugHistory;
use Phil\SlugBundle\Infrastructure\Doctrine\SlugHistorySchemaListener;
use Phil\SlugBundle\Infrastructure\Doctrine\SlugHistoryTable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The tables on a real server read from the environment: the same former slug in the scopes `Blog`, `blog`, `BLOG` and `blög` is four rows.
 */
abstract class ServerSlugHistoryTableCollationTestCase extends TestCase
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
            ['former_slug' => 'old-title', 'subject' => 'post-7', 'current_slug' => 'new-title', 'recorded_at' => '2026-11-17 10:00:00', 'scope' => 'Blog'],
            ['former_slug' => 'old-title', 'subject' => 'post-7', 'current_slug' => 'new-title', 'recorded_at' => '2026-11-17 10:00:00', 'scope' => 'blog'],
            ['former_slug' => 'old-title', 'subject' => 'post-7', 'current_slug' => 'new-title', 'recorded_at' => '2026-11-17 10:00:00', 'scope' => 'BLOG'],
            ['former_slug' => 'old-title', 'subject' => 'post-7', 'current_slug' => 'new-title', 'recorded_at' => '2026-11-17 10:00:00', 'scope' => 'blög'],
        ] as $row) {
            $connection->insert(SlugHistoryTable::NAME, $row);
        }

        foreach (['Blog', 'blog', 'BLOG', 'blög'] as $value) {
            self::assertSame([$value], $connection->fetchFirstColumn('SELECT scope FROM '.SlugHistoryTable::NAME.' WHERE scope = ?', [$value]), $value);
        }
    }

    /**
     * The listener of the version before gave no platform, so that its tables folded case and accents on MySQL.
     */
    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $connection = $this->connection();
        $manager = $connection->createSchemaManager();

        foreach (SlugHistoryTable::configure(Schema::editor()->create())->getTables() as $table) {
            $manager->dropTable($table->getObjectName()->toString());
            $manager->createTable($table);
        }

        $history = new DoctrineSlugHistory($connection, new MockClock('2026-12-01 10:00:00 UTC'));
        $history->record('post', 'ada', Slug::fromString('first'), Slug::fromString('second'));
        $history->record('post', '42', Slug::fromString('third'), Slug::fromString('fourth'));

        $rows = $connection->fetchAllAssociative('SELECT * FROM '.SlugHistoryTable::NAME);
        self::assertCount(2, $rows);

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $event = new GenerateSchemaEventArgs($entityManager, Schema::editor()->create());
        new SlugHistorySchemaListener($connection)->postGenerateSchema($event);

        foreach ($event->getSchema()->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $connection->fetchAllAssociative('SELECT * FROM '.SlugHistoryTable::NAME));

        foreach (['Ada', 'adà', 'ada ', '42 '] as $i => $subject) {
            $history->record('post', $subject, Slug::fromString('former-'.$i), Slug::fromString('current-'.$i));
        }

        $history->forget('post', '42 ');

        self::assertEquals(
            ['first' => 'second', 'third' => 'fourth', 'former-0' => 'current-0', 'former-1' => 'current-1', 'former-2' => 'current-2'],
            array_map(static fn (Slug $slug): string => $slug->value, iterator_to_array($history->formerSlugs('post'))),
        );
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
        $schema = SlugHistoryTable::configure(Schema::editor()->create(), $connection->getDatabasePlatform());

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
