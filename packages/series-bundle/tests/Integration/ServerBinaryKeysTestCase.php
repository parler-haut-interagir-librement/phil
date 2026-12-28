<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Integration;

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
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SeriesBundle\Infrastructure\Doctrine\DoctrineSeriesRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the readings and the starts of `Ann`, `ann`, `ánn` and `Ann` followed by a space, and the targets
 * `article:A` and `article:a`, stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private const string SERIES = '01JKT00000000000000000000A';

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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_series_entry', 'phil_series_reading', 'phil_series_start']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $series = new DoctrineSeriesRepository($entityManager);
        $article = new Target('article', 'A');

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            self::assertNull($series->findReading($member, $article), $member);
            self::assertNull($series->findStart($member, self::SERIES), $member);
            self::assertSame([[], [], [], 0], [$series->readingsIn($member, self::SERIES), $series->readingsOf($member), $series->startsOf($member), $series->forget($member)], $member);
        }

        $at = $this->at('2026-12-02');
        self::assertNull($series->findReading('Ann', new Target('article', 'a')));
        self::assertNull($series->findEntryByTarget(self::SERIES, new Target('article', 'a')));
        self::assertSame([], $series->entriesOf(new Target('article', 'a')));

        $series->saveEntry(new Entry('01JKT0000000000000000000B1', self::SERIES, new Target('article', 'a'), 'Another', 2, $at));
        $series->saveReading(new Reading('01JKT0000000000000000000B2', 'ann', $article, $at));
        $series->saveStart(new SeriesStart('01JKT0000000000000000000B3', 'ann', self::SERIES, $at));

        $entityManager->clear();

        self::assertSame([1, 1], [\count($series->readingsIn('Ann', self::SERIES)), \count($series->readingsIn('ann', self::SERIES))]);
        self::assertSame(2, $series->forget('ann'));
        self::assertSame([1, 1], [\count($series->readingsOf('Ann')), \count($series->startsOf('Ann'))]);
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $entityManager->persist(new Entry('01JKT0000000000000000000A1', self::SERIES, new Target('article', 'A'), 'An article', 1, $at));
        $entityManager->persist(new Reading('01JKT0000000000000000000A2', 'Ann', new Target('article', 'A'), $at));
        $entityManager->persist(new SeriesStart('01JKT0000000000000000000A3', 'Ann', self::SERIES, $at));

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
