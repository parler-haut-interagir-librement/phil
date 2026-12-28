<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Integration;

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
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the bookmarks and the lists of `Ann`, `ann`, `ánn` and `Ann` followed by a space, and the targets `page:A`
 * and `page:a`, stay apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_bookmark', 'phil_bookmark_list']);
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

        $bookmarks = new DoctrineBookmarkRepository($entityManager);
        $page = new Target('page', 'A');

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            self::assertNull($bookmarks->findByTarget($member, $page), $member);
            self::assertNull($bookmarks->findListByName($member, 'read'), $member);
            self::assertSame([[], [], [], [], 0, 0, 0], [$bookmarks->bookmarks($member, null, 10, 0), $bookmarks->allOf($member), $bookmarks->lists($member), $bookmarks->among($member, ['page' => ['A']]), $bookmarks->count($member), $bookmarks->countLists($member), $bookmarks->forget($member)], $member);
        }

        $at = $this->at('2026-12-02');
        self::assertNull($bookmarks->findByTarget('Ann', new Target('page', 'a')));
        self::assertSame([0, 0], [$bookmarks->markTargetRemoved(new Target('page', 'a'), $at), $bookmarks->relabelTarget(new Target('page', 'a'), 'Other')]);

        $bookmarks->save(new Bookmark('01JKT0000000000000000000B1', 'ann', $page, 'Page', $at));
        $bookmarks->save(new Bookmark('01JKT0000000000000000000B2', 'Ann', new Target('page', 'a'), 'Page', $at));
        $bookmarks->saveList(new BookmarkList('01JKT0000000000000000000B3', 'ann', 'Read', $at));

        $entityManager->clear();

        self::assertSame([2, 1, 1, 1], [$bookmarks->count('Ann'), $bookmarks->count('ann'), $bookmarks->countLists('Ann'), $bookmarks->countLists('ann')]);
        self::assertSame(1, $bookmarks->forget('ann'));
        self::assertSame([2, 1], [\count($bookmarks->allOf('Ann')), \count($bookmarks->lists('Ann'))]);
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $entityManager->persist(new Bookmark('01JKT0000000000000000000A1', 'Ann', new Target('page', 'A'), 'Page', $at));
        $entityManager->persist(new BookmarkList('01JKT0000000000000000000A2', 'Ann', 'Read', $at));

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
