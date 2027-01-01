<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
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
use Phil\IdeasBundle\Application\IdeaBox;
use Phil\IdeasBundle\Application\Supports;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;
use Phil\IdeasBundle\Infrastructure\Defaults\ConfiguredBoardRules;
use Phil\IdeasBundle\Infrastructure\Doctrine\DoctrineIdeaRepository;
use Phil\IdeasBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\IdeasBundle\Tests\Unit\Fixture\Policy;
use Phil\Ranking\Ranker;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DoctrineIdeaRepository::class)]
#[CoversClass(Idea::class)]
#[CoversClass(Support::class)]
#[CoversClass(IdeaUpdate::class)]
#[CoversClass(Consultation::class)]
final class DoctrineIdeaRepositoryTest extends RepositoryContract
{
    use AssertsThrown;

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
    protected function store(): IdeaRepositoryInterface
    {
        return new DoctrineIdeaRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }

    #[Override]
    protected function keepAll(array $supports): void
    {
        foreach ($supports as $support) {
            $this->entityManager->persist($support);
        }

        $this->entityManager->flush();
    }

    public function testEveryInstantIsKeptInUtc(): void
    {
        $types = [];

        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->fieldMappings as $field => $mapping) {
                if (str_starts_with($mapping->type, 'datetime')) {
                    $types[$metadata->getName().'::'.$field] = $mapping->type;
                }
            }
        }

        self::assertNotSame([], $types);
        self::assertSame(array_fill_keys(array_keys($types), 'datetime_utc_immutable'), $types);
    }

    public function testTheTables(): void
    {
        self::assertSame(
            ['phil_ideas_idea', 'phil_ideas_support', 'phil_ideas_update', 'phil_ideas_consultation'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Idea::class, Support::class, IdeaUpdate::class, Consultation::class]),
        );
    }

    public function testWhatWasPendingIsSavedFirst(): void
    {
        $this->entityManager->persist(new Idea(self::I1, 'product', 'bob', 'An idea kept pending', 'Text.', $this->at('2026-12-01 10:00')));
        self::assertSame(1, $this->store()->reassign('bob', 'ghost'));
        self::assertSame('ghost', $this->store()->find(self::I1)?->author());

        $this->entityManager->persist(new Idea(self::I2, 'product', 'bob', 'Another idea kept pending', 'Text.', $this->at('2026-12-01 10:00')));
        self::assertSame(self::I2, $this->store()->change(self::I2, static function (): void {})?->id());

        $this->entityManager->persist(new Support(self::I1, 'product', 'cy', $this->at('2026-12-01 11:00')));
        self::assertSame(1, $this->store()->activateSupports(self::I1, false));

        $this->entityManager->persist(new Support(self::I2, 'product', 'dee', $this->at('2026-12-01 11:00')));
        self::assertSame(1, $this->store()->moveSupports(self::I2, self::I1, 'ana', true));

        $duplicate = new Idea(self::I3, 'product', 'bob', 'An idea kept pending', 'Text.', $this->at('2026-12-01 10:00'));
        $duplicate->mergeInto(self::I2, $this->at('2026-12-01 10:00'));

        $this->entityManager->persist($duplicate);
        self::assertSame(1, $this->store()->retarget(self::I2, self::I1));

        $this->entityManager->persist(new Consultation(self::C1, 'product', 'poll', 'Which?', [self::I1, self::I2], ConsultationBallot::Single, 'mod', $this->at('2026-12-01 10:00')));
        self::assertTrue($this->store()->closeConsultation(self::C1, new ConsultationResult(0, []), null, $this->at('2026-12-02 10:00')));
    }

    /**
     * SQLite has no FOR UPDATE: the lock is the write that comes first.
     */
    public function testAnotherRequestDoesNotWriteWhileTheLockIsHeld(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'phil-lock-');
        self::assertIsString($file);

        try {
            [$first, $second] = array_map(function () use ($file): EntityManager {
                $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file]);
                $connection->executeStatement('PRAGMA busy_timeout = 0');

                return new EntityManager($connection, $this->entityManager->getConfiguration());
            }, [1, 2]);
            new SchemaTool($first)->createSchema($first->getMetadataFactory()->getAllMetadata());
            new DoctrineIdeaRepository($first)->save(new Idea(self::I1, 'product', 'ana', 'A dark theme for the editor', 'Text.', $this->at('2026-12-01 10:00')));

            new DoctrineIdeaRepository($first)->change(self::I1, static function () use ($second): void {
                self::assertThrown(DriverException::class, 'database is locked', static fn (): ?Idea => new DoctrineIdeaRepository($second)->change(self::I1, static function (): void {}));
            });
        } finally {
            unlink($file);
        }
    }

    public function testACountChangedMeanwhileIsWritten(): void
    {
        $other = new DoctrineIdeaRepository(new EntityManager($this->entityManager->getConnection(), $this->entityManager->getConfiguration()));
        $supports = static fn (IdeaRepositoryInterface $store): Supports => new Supports(new IdeaBox($store, new Policy(), new ConfiguredBoardRules(null, null, []), new Ranker()), new MockClock('2026-12-03 10:00:00 UTC'));
        $this->store()->save($this->idea(self::I1, '2026-12-01 10:00'));
        $supports($this->store())->support('bob', self::I1);

        $supports($other)->withdraw('bob', self::I1);
        $supports($this->store())->support('cy', self::I1);

        self::assertEquals([1], $this->entityManager->getConnection()->fetchFirstColumn('SELECT supports FROM phil_ideas_idea'));
    }

    public function testASupportIsInsertedSoThatTheKeyLetsItThroughOnce(): void
    {
        self::assertSame('INSERT INTO t (idea_id, member, board, created_at, active) VALUES (?, ?, ?, ?, ?) ON CONFLICT (idea_id, member) DO NOTHING', DoctrineIdeaRepository::insertSupport(new PostgreSQLPlatform(), 't'));
        self::assertSame('INSERT IGNORE INTO t (idea_id, member, board, created_at, active) VALUES (?, ?, ?, ?, ?)', DoctrineIdeaRepository::insertSupport(new MySQLPlatform(), 't'));
        self::assertSame('INSERT IGNORE INTO t (idea_id, member, board, created_at, active) VALUES (?, ?, ?, ?, ?)', DoctrineIdeaRepository::insertSupport(new MariaDBPlatform(), 't'));
        self::assertSame('INSERT OR IGNORE INTO t (idea_id, member, board, created_at, active) VALUES (?, ?, ?, ?, ?)', DoctrineIdeaRepository::insertSupport(new SQLitePlatform(), 't'));
        self::assertSame('INSERT INTO t (idea_id, member, board, created_at, active) VALUES (?, ?, ?, ?, ?)', DoctrineIdeaRepository::insertSupport(new OraclePlatform(), 't'));
    }

    public function testElsewhereTheConflictOfAPlainInsertIsCaught(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'phil-ideas-');
        self::assertIsString($file);

        try {
            $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
            $configuration->enableNativeLazyObjects(true);
            $created = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file]), $configuration);
            new SchemaTool($created)->createSchema($created->getMetadataFactory()->getAllMetadata());
            $created->getConnection()->close();

            // A platform that none of the inserts that ignore a conflict matches: the plain insert meets the key.
            $entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file], new Configuration()->setMiddlewares([new OracleSpeaking()])), $configuration);
            $repository = new DoctrineIdeaRepository($entityManager);

            self::assertTrue($repository->saveSupport(new Support(self::I1, 'product', 'bob', $this->at('2026-12-03 12:00'))));
            self::assertFalse($repository->saveSupport(new Support(self::I1, 'product', 'bob', $this->at('2026-12-03 13:00'))));
            self::assertTrue($entityManager->isOpen());
            self::assertSame(1, $repository->countSupports(self::I1));
            $entityManager->getConnection()->close();
        } finally {
            unlink($file);
        }
    }

    public function testNoQueryWithoutIdeasToLookAmong(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('createQueryBuilder');
        $entityManager->expects(self::never())->method('flush');

        self::assertSame([], new DoctrineIdeaRepository($entityManager)->supportedAmong('cy', []));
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
