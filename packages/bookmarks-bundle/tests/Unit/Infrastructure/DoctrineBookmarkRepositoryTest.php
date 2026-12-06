<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Exception\LimitReached;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineBookmarkRepository::class)]
final class DoctrineBookmarkRepositoryTest extends RepositoryContract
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
    protected function store(): BookmarkRepositoryInterface
    {
        return new DoctrineBookmarkRepository($this->entityManager);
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
            ['phil_bookmark', 'phil_bookmark_list'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Bookmark::class, BookmarkList::class]),
        );
    }

    public function testOneBookmarkPerMemberAndTarget(): void
    {
        $this->bookmark(self::B1);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->bookmark(self::B2);
    }

    public function testARefusedTransactionSavesNothingAndLeavesTheStoreOpen(): void
    {
        try {
            $this->store()->transactional(function (): never {
                $this->list(self::L1);

                throw LimitReached::lists(1);
            });
        } catch (LimitReached) {
        }

        self::assertTrue($this->entityManager->isOpen());
        self::assertFalse($this->entityManager->getConnection()->isTransactionActive());
        self::assertEquals(0, $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_bookmark_list'));

        $this->bookmark(self::B1);
        $this->refresh();
        self::assertNotNull($this->store()->find(self::B1));
    }

    public function testATransactionSavesWhatWasPendingAtItsEnd(): void
    {
        $this->store()->transactional(function (): void {
            $this->entityManager->persist(new BookmarkList(self::L1, 'ana', 'Exam', self::at('2026-12-02 10:00')));
        });

        self::assertEquals(1, $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_bookmark_list'));
    }

    public function testAMassUpdateSavesWhatWasPendingFirst(): void
    {
        $this->entityManager->persist(new Bookmark(self::B1, 'ana', new Target('lesson', '1'), 'Old', self::at('2026-12-02 10:00')));

        self::assertSame(1, $this->store()->relabelTarget(new Target('lesson', '1'), 'New'));
        self::assertSame(1, $this->store()->markTargetRemoved(new Target('lesson', '1'), self::at('2026-12-03')));
    }

    public function testRemovingAListAndForgettingSaveWhatWasPendingFirst(): void
    {
        $list = $this->list(self::L1);
        $pending = new Bookmark(self::B1, 'ana', new Target('lesson', '1'), 'L', self::at('2026-12-02 10:00'));
        $pending->file(self::L1);

        $this->entityManager->persist($pending);
        $this->store()->removeList($list);
        $this->refresh();

        self::assertNull($this->store()->find(self::B1)?->listId());

        $this->entityManager->persist(new Bookmark(self::B2, 'ana', new Target('lesson', '2'), 'L', self::at('2026-12-02 10:00')));
        self::assertSame(2, $this->store()->forget('ana'));
    }

    public function testForgettingDetachesTheMembersObjectsOnly(): void
    {
        $list = $this->list(self::L1);
        $bookmark = $this->bookmark(self::B1);
        $other = $this->bookmark(self::B2, 'bob');
        $otherList = $this->list(self::L2, 'bob');

        $this->store()->forget('ana');

        self::assertFalse($this->entityManager->contains($list));
        self::assertFalse($this->entityManager->contains($bookmark));
        self::assertTrue($this->entityManager->contains($other));
        self::assertTrue($this->entityManager->contains($otherList));
    }

    public function testAMassUpdateReadsAgainOnlyTheBookmarksOfTheTarget(): void
    {
        $other = $this->bookmark(self::B1, target: '2');
        $this->entityManager->getConnection()->executeStatement("UPDATE phil_bookmark SET note = 'elsewhere'");

        $this->store()->relabelTarget(new Target('lesson', '1'), 'New');
        $this->store()->markTargetRemoved(new Target('lesson', '1'), self::at('2026-12-03'));

        self::assertSame('', $other->note());
    }

    public function testATransactionIsCommitted(): void
    {
        $this->store()->transactional(fn (): BookmarkList => $this->list(self::L1));

        self::assertFalse($this->entityManager->getConnection()->isTransactionActive());
    }
}
