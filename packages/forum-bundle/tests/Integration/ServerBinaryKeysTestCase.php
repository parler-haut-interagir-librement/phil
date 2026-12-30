<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Integration;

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
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use Phil\ForumBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use Phil\ForumBundle\Tests\Unit\Fixture\DoctrineStore;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the votes, the read marks, the threads and the replies of `Ann`, `ann`, `ánn` and `Ann` followed by a
 * space, and the forums `News` and `news`, stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private const string THREAD = '01JKT00000000000000000000A';

    private const string POST = '01JKP00000000000000000000A';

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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_forum_forum', 'phil_forum_post', 'phil_forum_read_mark', 'phil_forum_thread', 'phil_forum_vote']);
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

        $forum = DoctrineStore::of($entityManager);
        $at = $this->at('2026-12-01');

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            $this->assertNothingIsOf($member, $forum, $at);
        }

        self::assertNull($forum->findForum('news'));
        self::assertSame([[], 0], [$forum->childrenOf('news', 10), $forum->countThreadsIn('news')]);

        $forum->saveForum(new Forum('news', 'Other news'));
        $forum->saveVote(new Vote(self::POST, self::THREAD, 'ann', $at));
        $forum->saveReadMark(new ReadMark(self::THREAD, 'ann', $this->at('2026-12-02')));

        $entityManager->clear();

        self::assertSame([3, 'ann', 'Ann'], [$forum->countVotes(self::POST), $forum->vote(self::POST, 'ann')?->voter(), $forum->vote(self::POST, 'Ann')?->voter()]);
        self::assertSame(['News', 'Other news'], [$forum->findForum('News')?->title(), $forum->findForum('news')?->title()]);
        self::assertSame(1, $forum->removeReadMarksOf('ann'));
        $forum->removeVotes($forum->votesBy('ann', 10));
        self::assertEquals([self::THREAD => $at], $forum->readMarksAmong('Ann', [self::THREAD]));
        self::assertSame([self::POST], $forum->votedAmong('Ann', [self::POST]));
        self::assertSame(2, $forum->reassign('Ann', 'former'));
    }

    private function assertNothingIsOf(string $member, DoctrineForumRepository $forum, DateTimeImmutable $at): void
    {
        self::assertNull($forum->vote(self::POST, $member), $member);
        self::assertNull($forum->readMark(self::THREAD, $member), $member);
        self::assertNull($forum->lastReplyBy(self::THREAD, $member), $member);
        self::assertSame([[], [], []], [$forum->votesBy($member, 10), $forum->votedAmong($member, [self::POST]), $forum->readMarksAmong($member, [self::THREAD])], $member);
        self::assertSame([0, 0, 0, 0], [$forum->countThreadsSince($member, $at), $forum->countRepliesSince($member, $at), $forum->removeReadMarksOf($member), $forum->reassign($member, 'former')], $member);
    }

    /**
     * The rows of `Ann` and of `bob`, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $entityManager->persist(new Forum('News', 'News'));
        $entityManager->persist(new Forum('Club', 'Club', 'News'));
        $entityManager->persist(new Thread(self::THREAD, 'News', 'Ann', 'A thread', null, 'Text.', [], $at));
        $entityManager->persist(new Post(self::POST, self::THREAD, 'Ann', 'A reply.', null, $at));

        foreach (['Ann', 'bob'] as $member) {
            $entityManager->persist(new Vote(self::POST, self::THREAD, $member, $at));
            $entityManager->persist(new ReadMark(self::THREAD, $member, $at));
        }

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
        $config = ORMSetup::createAttributeMetadataConfig(DoctrineStore::paths(), true);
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
