<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineForumRepository::class)]
final class DoctrineForumRepositoryTest extends RepositoryContract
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
    protected function store(): ForumRepositoryInterface
    {
        return new DoctrineForumRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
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
            ['phil_forum_forum', 'phil_forum_thread', 'phil_forum_post', 'phil_forum_vote', 'phil_forum_read_mark'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Forum::class, Thread::class, Post::class, Vote::class, ReadMark::class]),
        );
    }

    public function testReassigningSavesWhatWasPendingFirst(): void
    {
        $thread = new Thread(self::T1, 'general', 'bob', 'Kept pending', null, 'Text.', [], $this->at('2026-12-01 10:00'));
        $this->entityManager->persist($thread);

        self::assertSame(1, $this->store()->reassign('bob', 'ghost'));
        self::assertSame('ghost', $this->store()->find(self::T1)?->author());
    }

    public function testMovingSavesWhatWasPendingFirst(): void
    {
        $this->thread(self::T1, '2026-12-01 10:00');
        $this->entityManager->persist(new Post(self::P1, self::T1, 'bob', 'Pending.', null, $this->at('2026-12-01 11:00')));
        $this->entityManager->persist(new Vote(self::P2, self::T1, 'cy', $this->at('2026-12-01 11:00')));
        $this->store()->moveAll(self::T1, self::T2);
        $this->entityManager->persist(new Vote(self::P3, self::T1, 'cy', $this->at('2026-12-01 11:00')));
        $this->store()->moveVotes([self::P3], self::T3);
        $this->refresh();

        self::assertSame(self::T2, $this->store()->findPost(self::P1)?->threadId());
        self::assertSame(self::T2, $this->store()->vote(self::P2, 'cy')?->threadId());
        self::assertSame(self::T3, $this->store()->vote(self::P3, 'cy')?->threadId());
    }

    public function testNoQueryWithoutSubjectsToLookAmong(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('createQueryBuilder');
        $entityManager->expects(self::never())->method('flush');
        $repository = new DoctrineForumRepository($entityManager);

        self::assertSame([], $repository->votedAmong('cy', []));
        self::assertSame([], $repository->readMarksAmong('cy', []));
        $repository->moveVotes([], self::T1);
    }
}
