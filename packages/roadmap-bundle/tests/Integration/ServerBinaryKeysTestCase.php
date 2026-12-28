<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Integration;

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
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Phil\RoadmapBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\RoadmapBundle\Infrastructure\Doctrine\DoctrineRoadmapRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the boards, and what `Ann`,
 * `ann`, `ánn` and `Ann` followed by a space planned and linked, stay apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_roadmap_item', 'phil_roadmap_link']);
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

        $roadmap = new DoctrineRoadmapRepository($entityManager);
        self::assertSame([], $roadmap->column('product', Horizon::Now, 10, 0));

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            self::assertSame(0, $roadmap->reassign($member, 'former'), $member);
        }

        $this->write($entityManager, 'C', 'product', 'ann');
        $entityManager->flush();
        $entityManager->clear();

        self::assertSame([['Item A'], ['Item C']], array_map(static fn (string $board): array => array_map(static fn (RoadmapItem $item): string => $item->title(), $roadmap->column($board, Horizon::Now, 10, 0)), ['Product', 'product']));
        self::assertSame(2, $roadmap->reassign('ann', 'former'));
        self::assertSame(['Ann', 'former'], [$roadmap->find($this->id('A'))?->createdBy(), $roadmap->find($this->id('C'))?->createdBy()]);
        self::assertSame(['Ann', 'former'], [$roadmap->linkOf($this->id('A'))?->linkedBy(), $roadmap->linkOf($this->id('C'))?->linkedBy()]);
        self::assertSame(2, $roadmap->reassign('Ann', 'former'));
    }

    /**
     * Rows written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $this->write($entityManager, 'A', 'Product', 'Ann');
        $this->write($entityManager, 'B', 'site', 'bob');

        $entityManager->flush();
        $entityManager->clear();
    }

    /**
     * An item of the board planned by the member, and the idea they linked to it.
     */
    private function write(EntityManager $entityManager, string $letter, string $board, string $member): void
    {
        $id = $this->id($letter);
        $entityManager->persist(new RoadmapItem($id, $board, 'Item '.$letter, null, Horizon::Now, $member, $this->at('2026-12-01')));
        $entityManager->persist(new IdeaLink($id, $id, $member, $this->at('2026-12-01')));
    }

    private function id(string $letter): string
    {
        return '01JKT00000000000000000000'.$letter;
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
