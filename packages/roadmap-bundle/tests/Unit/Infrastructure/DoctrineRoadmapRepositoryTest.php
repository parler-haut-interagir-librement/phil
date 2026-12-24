<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\ServerVersionProvider;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Phil\RoadmapBundle\Infrastructure\Doctrine\DoctrineRoadmapRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineRoadmapRepository::class)]
#[CoversClass(RoadmapItem::class)]
#[CoversClass(IdeaLink::class)]
final class DoctrineRoadmapRepositoryTest extends RepositoryContract
{
    private EntityManager $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    #[Override]
    protected function store(): RoadmapRepositoryInterface
    {
        return new DoctrineRoadmapRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }

    public function testTheTables(): void
    {
        self::assertSame(
            ['phil_roadmap_item', 'phil_roadmap_link'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [RoadmapItem::class, IdeaLink::class]),
        );
    }

    public function testTheInsertOfALinkOnEachPlatform(): void
    {
        $values = 't (idea_id, item_id, linked_by, linked_at) VALUES (?, ?, ?, ?)';

        self::assertSame('INSERT INTO '.$values.' ON CONFLICT (idea_id) DO NOTHING', DoctrineRoadmapRepository::insertLink(new PostgreSQLPlatform(), 't'));
        self::assertSame('INSERT IGNORE INTO '.$values, DoctrineRoadmapRepository::insertLink(new MySQLPlatform(), 't'));
        self::assertSame('INSERT IGNORE INTO '.$values, DoctrineRoadmapRepository::insertLink(new MariaDBPlatform(), 't'));
        self::assertSame('INSERT OR IGNORE INTO '.$values, DoctrineRoadmapRepository::insertLink(new SQLitePlatform(), 't'));
        self::assertSame('INSERT INTO '.$values, DoctrineRoadmapRepository::insertLink(new OraclePlatform(), 't'));
    }

    public function testALinkLoadedBeforeItsDeletionIsForgotten(): void
    {
        $this->item(self::T1, '10:00');
        $this->store()->link(new IdeaLink(self::D1, self::T1, 'ed', $this->at('10:01')));
        $this->store()->link(new IdeaLink(self::D2, self::T1, 'ed', $this->at('10:01')));
        self::assertNotNull($this->store()->linkOf(self::D1));
        self::assertNotNull($this->store()->linkOf(self::D2));

        $this->store()->unlink(self::T1, self::D1);

        self::assertNull($this->store()->linkOf(self::D1));
        self::assertSame(self::T1, $this->store()->linkOf(self::D2)?->itemId());
    }

    public function testElsewhereTheConflictOfAPlainInsertIsCaught(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'phil-roadmap-');
        self::assertIsString($file);

        try {
            $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
            $configuration->enableNativeLazyObjects(true);
            $created = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file]), $configuration);
            new SchemaTool($created)->createSchema($created->getMetadataFactory()->getAllMetadata());
            $created->getConnection()->close();

            // A platform that none of the inserts that ignore a conflict matches: the plain insert meets the key.
            $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file], new Configuration()->setMiddlewares([new OracleSpeaking()])), $configuration);
            $repository = new DoctrineRoadmapRepository($entityManager);

            self::assertTrue($repository->link(new IdeaLink(self::D1, self::T1, 'ed', $this->at('10:01'))));
            self::assertFalse($repository->link(new IdeaLink(self::D1, self::T2, 'ed', $this->at('10:02'))));
            self::assertTrue($entityManager->isOpen());
            self::assertSame(1, $repository->countLinks(self::T1));
            $entityManager->getConnection()->close();
        } finally {
            unlink($file);
        }
    }

    public function testAnErasedMemberIsReadBackFromItemsAlreadyLoaded(): void
    {
        $this->item(self::T1, '10:00', author: 'ana');
        $loaded = $this->store()->find(self::T1);
        self::assertNotNull($loaded);

        $this->store()->reassign('ana', 'ghost');
        $found = $this->store()->find(self::T1);

        self::assertNotNull($found);
        self::assertSame('ghost', $found->createdBy());
    }

    public function testAnErasedMemberIsGivenTheItemsNotFlushedYet(): void
    {
        $this->entityManager->persist(new RoadmapItem(self::T1, 'product', 'Dark mode', null, Horizon::Next, 'ana', $this->at('10:00')));

        self::assertSame(1, $this->store()->reassign('ana', 'ghost'));
        self::assertSame('ghost', $this->store()->find(self::T1)?->createdBy());
    }

    public function testNoQueryWithoutIdeasToLookAmong(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('createQueryBuilder');

        self::assertSame([], new DoctrineRoadmapRepository($entityManager)->linksAmong([]));
    }
}

/**
 * A SQLite connection that says it is Oracle, so that the repository writes the plain insert and meets the key.
 */
final class OracleSpeaking implements Middleware
{
    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            #[Override]
            public function getDatabasePlatform(ServerVersionProvider $versionProvider): OraclePlatform
            {
                return new OraclePlatform();
            }
        };
    }
}
