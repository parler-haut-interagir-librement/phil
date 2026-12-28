<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Infrastructure\Doctrine;

use Closure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Throwable;

/**
 * The bookmarks in Doctrine: each write is flushed before the method returns, within the transaction of
 * `transactional()` when one runs, and the listings sort and filter in SQL on the indexed columns. A transaction is
 * undone by the connection, so that a refusal leaves the entity manager open; after a mass update, the objects already
 * loaded are read again rather than detached from their caller. A member is compared with the length of the identifier
 * too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineBookmarkRepository implements BookmarkRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $result = $work();
            $this->entityManager->flush();
            $connection->commit();
        } catch (Throwable $throwable) {
            $connection->rollBack();

            throw $throwable;
        }

        return $result;
    }

    #[Override]
    public function find(string $id): ?Bookmark
    {
        return $this->entityManager->find(Bookmark::class, $id);
    }

    #[Override]
    public function findByTarget(string $member, Target $target): ?Bookmark
    {
        $bookmark = $this->entityManager->getRepository(Bookmark::class)->findOneBy(['member' => $member, 'targetType' => $target->type, 'targetId' => $target->id]);

        return $bookmark?->member() === $member ? $bookmark : null;
    }

    #[Override]
    public function save(Bookmark $bookmark): void
    {
        $this->entityManager->persist($bookmark);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Bookmark $bookmark): void
    {
        $this->entityManager->remove($bookmark);
        $this->entityManager->flush();
    }

    #[Override]
    public function count(string $member): int
    {
        return (int) $this->bookmarksOf($member)->select('COUNT(b.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function bookmarks(string $member, ?string $listId, int $limit, int $offset): array
    {
        $query = $this->bookmarksOf($member);

        if (null !== $listId) {
            $query->andWhere('b.listId = :list')->setParameter('list', $listId);
        }

        /** @var list<Bookmark> */
        return $query->orderBy('b.createdAt', 'DESC')->addOrderBy('b.id', 'DESC')->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getResult();
    }

    /**
     * One query by target type: a query of `(type = ? AND id IN (...)) OR ...` is read by the `member` prefix of the
     * index alone on SQLite, through every bookmark of the member.
     */
    #[Override]
    public function among(string $member, array $targets): array
    {
        ksort($targets);
        $found = [];

        foreach ($targets as $type => $ids) {
            if ([] === $ids) {
                continue;
            }

            /** @var list<Bookmark> $bookmarks */
            $bookmarks = $this->bookmarksOf($member)
                ->andWhere('b.targetType = :type')
                ->andWhere('b.targetId IN (:ids)')
                ->setParameter('type', $type)
                ->setParameter('ids', $ids)
                ->orderBy('b.targetId')
                ->getQuery()
                ->getResult();
            array_push($found, ...$bookmarks);
        }

        return $found;
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        /** @var list<Bookmark> */
        return $this->entityManager->createQueryBuilder()
            ->select('b')
            ->from(Bookmark::class, 'b')
            ->where('b.remindAt <= :now')
            ->setParameter('now', $now)
            ->orderBy('b.remindAt')
            ->addOrderBy('b.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function markTargetRemoved(Target $target, DateTimeImmutable $at): int
    {
        return $this->update(
            $target,
            static fn (QueryBuilder $query): QueryBuilder => $query->set('b.targetRemovedAt', ':at')->andWhere('b.targetRemovedAt IS NULL')->setParameter('at', $at),
        );
    }

    #[Override]
    public function relabelTarget(Target $target, string $label): int
    {
        return $this->update(
            $target,
            static fn (QueryBuilder $query): QueryBuilder => $query->set('b.label', ':label')->andWhere('b.label <> :label')->setParameter('label', $label),
        );
    }

    #[Override]
    public function findList(string $id): ?BookmarkList
    {
        return $this->entityManager->find(BookmarkList::class, $id);
    }

    #[Override]
    public function findListByName(string $member, string $nameKey): ?BookmarkList
    {
        $list = $this->entityManager->getRepository(BookmarkList::class)->findOneBy(['member' => $member, 'nameKey' => $nameKey]);

        return $list?->member() === $member ? $list : null;
    }

    #[Override]
    public function findListByShareHash(string $hash): ?BookmarkList
    {
        return $this->entityManager->getRepository(BookmarkList::class)->findOneBy(['shareHash' => $hash]);
    }

    #[Override]
    public function saveList(BookmarkList $list): void
    {
        $this->entityManager->persist($list);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeList(BookmarkList $list): void
    {
        $this->transactional(function () use ($list): void {
            $this->entityManager->flush();
            $this->entityManager->createQueryBuilder()
                ->update(Bookmark::class, 'b')
                ->set('b.listId', 'NULL')
                ->where('b.listId = :list')
                ->setParameter('list', $list->id())
                ->getQuery()
                ->execute();
            $this->entityManager->remove($list);
        });

        $this->reload(static fn (Bookmark $bookmark): bool => $bookmark->listId() === $list->id());
    }

    #[Override]
    public function countLists(string $member): int
    {
        return (int) $this->listsOf($member)->select('COUNT(l.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function lists(string $member): array
    {
        /** @var list<BookmarkList> */
        return $this->listsOf($member)->orderBy('l.nameKey')->addOrderBy('l.id')->getQuery()->getResult();
    }

    #[Override]
    public function allOf(string $member): array
    {
        /** @var list<Bookmark> */
        return $this->bookmarksOf($member)->orderBy('b.createdAt')->addOrderBy('b.id')->getQuery()->getResult();
    }

    #[Override]
    public function forget(string $member): int
    {
        $removed = $this->transactional(function () use ($member): int {
            $this->entityManager->flush();
            $this->entityManager->createQueryBuilder()->delete(BookmarkList::class, 'l')->where('l.member = :member AND LENGTH(l.member) = LENGTH(:member)')->setParameter('member', $member)->getQuery()->execute();
            $removed = $this->entityManager->createQueryBuilder()->delete(Bookmark::class, 'b')->where('b.member = :member AND LENGTH(b.member) = LENGTH(:member)')->setParameter('member', $member)->getQuery()->execute();

            return \is_int($removed) ? $removed : 0;
        });

        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap() as $objects) {
            foreach ($objects as $object) {
                if (($object instanceof Bookmark || $object instanceof BookmarkList) && $object->member() === $member) {
                    $this->entityManager->detach($object);
                }
            }
        }

        return $removed;
    }

    private function listsOf(string $member): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('l')->from(BookmarkList::class, 'l')->where('l.member = :member AND LENGTH(l.member) = LENGTH(:member)')->setParameter('member', $member);
    }

    private function bookmarksOf(string $member): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('b')->from(Bookmark::class, 'b')->where('b.member = :member AND LENGTH(b.member) = LENGTH(:member)')->setParameter('member', $member);
    }

    /**
     * Updates every bookmark of the target the query keeps, after the pending writes, then reads again those loaded.
     *
     * @param Closure(QueryBuilder): QueryBuilder $change
     */
    private function update(Target $target, Closure $change): int
    {
        $this->entityManager->flush();
        $changed = $change($this->entityManager->createQueryBuilder()->update(Bookmark::class, 'b'))
            ->andWhere('b.targetType = :type')
            ->andWhere('b.targetId = :id')
            ->setParameter('type', $target->type)
            ->setParameter('id', $target->id)
            ->getQuery()
            ->execute();
        $this->reload(static fn (Bookmark $bookmark): bool => $bookmark->target()->key() === $target->key());

        return \is_int($changed) ? $changed : 0;
    }

    /**
     * Reads again the bookmarks already loaded that a mass update may have changed.
     *
     * @param Closure(Bookmark): bool $changed
     */
    private function reload(Closure $changed): void
    {
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[Bookmark::class] ?? [] as $bookmark) {
            if ($bookmark instanceof Bookmark && $changed($bookmark)) {
                $this->entityManager->refresh($bookmark);
            }
        }
    }
}
