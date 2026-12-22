<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Benchmark;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\Bench\Attribute\Groups;
use Phil\BookmarksBundle\Application\Bookmarks;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository;
use Phil\BookmarksBundle\Infrastructure\Policy\OpenTargetPolicy;
use Symfony\Component\Clock\MockClock;

/**
 * The reads a page of buttons makes on each request, over the Doctrine store on SQLite in memory: a member's bookmarks
 * among the 50 targets of a page of two types, out of 10,000 bookmarks of 100 members, and the first page of 50 of the
 * member's bookmarks.
 */
#[Groups('bookmarks-bundle')]
final readonly class BookmarksBundleBench
{
    private Bookmarks $bookmarks;

    private EntityManager $entityManager;

    /** @var list<Target> */
    private array $page;

    public function __construct()
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model']);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $clock = new MockClock('2026-12-02 10:00:00 UTC');
        $this->bookmarks = new Bookmarks(new DoctrineBookmarkRepository($this->entityManager), new OpenTargetPolicy(), $clock);

        for ($member = 0; $member < 100; ++$member) {
            for ($i = 0; $i < 100; ++$i) {
                $this->bookmarks->add('member-'.$member, new Target(0 === $i % 2 ? 'lesson' : 'forum.thread', (string) ($member * 7 + $i)), 'Target '.$i);
                $clock->modify('+1 second');
            }

            $this->entityManager->clear();
        }

        $page = [];

        for ($i = 0; $i < 50; ++$i) {
            $page[] = new Target(0 === $i % 2 ? 'lesson' : 'forum.thread', (string) (350 + $i * 3));
        }

        $this->page = $page;
    }

    public function benchTheBookmarksAmongAPageOfTargets(): void
    {
        $this->bookmarks->among('member-50', $this->page);
        $this->entityManager->clear();
    }

    public function benchTheFirstPageOfAMembersBookmarks(): void
    {
        $this->bookmarks->bookmarks('member-50');
        $this->entityManager->clear();
    }
}
