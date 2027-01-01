<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Integration;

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
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\IdeasBundle\Infrastructure\Doctrine\DoctrineIdeaRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the supports and the ideas of `Ann`, `ann`, `ánn` and `Ann` followed by a space, and the boards `News`
 * and `news`, stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private const string IDEA = '01JKA00000000000000000000A';

    private const string OTHER = '01JKA00000000000000000000B';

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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_ideas_consultation', 'phil_ideas_idea', 'phil_ideas_support', 'phil_ideas_update']);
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

        $ideas = new DoctrineIdeaRepository($entityManager);
        $at = $this->at('2026-12-01');

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            $this->assertNothingIsOf($member, $ideas);
        }

        self::assertSame([[], 0], [$ideas->openConsultations('news', 10), $ideas->countActiveSupportsBy('Ann', 'news')]);

        self::assertTrue($ideas->saveSupport(new Support(self::OTHER, 'News', 'ann', $at)));
        self::assertSame([2, 'ann', 'Ann'], [$ideas->countSupports(self::OTHER), $ideas->support(self::OTHER, 'ann')?->member(), $ideas->support(self::OTHER, 'Ann')?->member()]);

        $ideas->removeSupports($ideas->supportsBy('ann', 10));
        self::assertSame([self::OTHER], $ideas->supportedAmong('Ann', [self::OTHER]));
        self::assertSame(3, $ideas->reassign('Ann', 'former'));
    }

    public function testMergingAnIdeaKeepsTheSupportsOfThoseWhoseIdentifierIsNotItsAuthors(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $ideas = new DoctrineIdeaRepository($entityManager);

        foreach (['ann', 'ánn', 'bob'] as $member) {
            $ideas->saveSupport(new Support(self::OTHER, 'News', $member, $this->at('2026-12-01')));
        }

        $ideas->saveSupport(new Support(self::IDEA, 'News', 'bob', $this->at('2026-12-01')));

        self::assertSame(2, $ideas->moveSupports(self::OTHER, self::IDEA, 'Ann', true));
        self::assertSame(['ánn', 'ann', 'bob'], array_map(static fn (string $member): ?string => $ideas->support(self::IDEA, $member)?->member(), ['ánn', 'ann', 'bob']));
        self::assertSame(3, $ideas->countSupports(self::IDEA));
    }

    private function assertNothingIsOf(string $member, DoctrineIdeaRepository $ideas): void
    {
        self::assertNull($ideas->support(self::OTHER, $member), $member);
        self::assertSame([[], [], [], [], [], []], [$ideas->supportsBy($member, 10), $ideas->supportsAfter($member, 10), $ideas->supportedAmong($member, [self::OTHER]), $ideas->ideasBy($member, 10), $ideas->updatesBy($member, 10), $ideas->consultationsBy($member, 10)], $member);
        self::assertSame([0, 0], [$ideas->countActiveSupportsBy($member, 'News'), $ideas->reassign($member, 'former')], $member);
    }

    /**
     * The rows of `Ann` and of `bob`, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $entityManager->persist(new Idea(self::IDEA, 'News', 'Ann', 'A first idea', 'Its text.', $at));
        $entityManager->persist(new Idea(self::OTHER, 'News', 'bob', 'Another idea', 'Its text.', $at));
        $entityManager->persist(new IdeaUpdate('01JKB00000000000000000000A', self::IDEA, 'Ann', null, null, 'Next.', $at));
        $entityManager->persist(new Consultation('01JKC00000000000000000000A', 'News', 'poll-1', 'Which first?', [self::IDEA, self::OTHER], ConsultationBallot::Single, 'Ann', $at));
        $entityManager->persist(new Support(self::IDEA, 'News', 'bob', $at));
        $entityManager->persist(new Support(self::OTHER, 'News', 'Ann', $at));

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
