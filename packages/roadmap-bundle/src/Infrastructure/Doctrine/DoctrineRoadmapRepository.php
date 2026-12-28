<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Domain\Enum\ItemState;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;

/**
 * The roadmap in Doctrine: each write is flushed before the method returns, the columns sort in SQL on the indexed
 * columns, and a link is added by an insert that the key on the idea lets through once, so that two editors linking
 * the same idea at once neither fail nor close the entity manager.
 */
final readonly class DoctrineRoadmapRepository implements RoadmapRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?RoadmapItem
    {
        return $this->entityManager->find(RoadmapItem::class, $id);
    }

    #[Override]
    public function save(RoadmapItem $item): void
    {
        $this->entityManager->persist($item);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(RoadmapItem $item): void
    {
        $this->entityManager->wrapInTransaction(function () use ($item): void {
            $this->deleteLinks('x.itemId = :item', ['item' => $item->id()]);
            $this->entityManager->remove($item);
        });
    }

    #[Override]
    public function column(string $board, Horizon $horizon, int $limit, int $offset): array
    {
        /** @var list<RoadmapItem> */
        return $this->items($board, ItemState::Open)
            ->andWhere('i.horizon = :horizon')
            ->setParameter('horizon', $horizon->value)
            ->orderBy('i.supports', 'DESC')
            ->addOrderBy('i.createdAt')
            ->addOrderBy('i.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function closed(string $board, ItemState $state, int $limit, int $offset): array
    {
        /** @var list<RoadmapItem> */
        return $this->items($board, $state)
            ->orderBy('i.closedAt', 'DESC')
            ->addOrderBy('i.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function link(IdeaLink $link): bool
    {
        $connection = $this->entityManager->getConnection();

        try {
            return 1 === $connection->executeStatement(
                self::insertLink($connection->getDatabasePlatform(), $this->entityManager->getClassMetadata(IdeaLink::class)->getTableName()),
                [$link->ideaId(), $link->itemId(), $link->linkedBy(), $link->linkedAt()],
                [Types::STRING, Types::STRING, Types::STRING, Types::DATETIME_UTC_IMMUTABLE],
            );
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /**
     * The insert of a link that does nothing when the idea is already linked: `ON CONFLICT DO NOTHING` on PostgreSQL,
     * `INSERT IGNORE` on MySQL and MariaDB, `INSERT OR IGNORE` on SQLite; elsewhere a plain insert, whose conflict is
     * caught.
     */
    public static function insertLink(AbstractPlatform $platform, string $table): string
    {
        $values = $table.' (idea_id, item_id, linked_by, linked_at) VALUES (?, ?, ?, ?)';

        return match (true) {
            $platform instanceof PostgreSQLPlatform => 'INSERT INTO '.$values.' ON CONFLICT (idea_id) DO NOTHING',
            $platform instanceof AbstractMySQLPlatform => 'INSERT IGNORE INTO '.$values,
            $platform instanceof SQLitePlatform => 'INSERT OR IGNORE INTO '.$values,
            default => 'INSERT INTO '.$values,
        };
    }

    #[Override]
    public function unlink(string $itemId, string $ideaId): bool
    {
        return $this->deleteLinks('x.itemId = :item AND x.ideaId = :idea', ['item' => $itemId, 'idea' => $ideaId]) > 0;
    }

    #[Override]
    public function linkOf(string $ideaId): ?IdeaLink
    {
        return $this->entityManager->find(IdeaLink::class, $ideaId);
    }

    #[Override]
    public function linksOf(string $itemId, int $limit): array
    {
        /** @var list<IdeaLink> */
        return $this->links()
            ->where('l.itemId = :item')
            ->setParameter('item', $itemId)
            ->orderBy('l.linkedAt')
            ->addOrderBy('l.ideaId')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countLinks(string $itemId): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(l.ideaId)')
            ->from(IdeaLink::class, 'l')
            ->where('l.itemId = :item')
            ->setParameter('item', $itemId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[Override]
    public function linksAmong(array $ideaIds): array
    {
        if ([] === $ideaIds) {
            return [];
        }

        /** @var list<IdeaLink> $links */
        $links = $this->links()->where('l.ideaId IN (:ideas)')->setParameter('ideas', $ideaIds)->getQuery()->getResult();
        $byIdea = [];

        foreach ($links as $link) {
            $byIdea[$link->ideaId()] = $link;
        }

        return $byIdea;
    }

    #[Override]
    public function reassign(string $member, string $replacement): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($member, $replacement): int {
            $this->entityManager->flush();
            $changed = $this->update(RoadmapItem::class, 'createdBy', $member, $replacement)
                + $this->update(IdeaLink::class, 'linkedBy', $member, $replacement);
            $this->entityManager->clear();

            return $changed;
        });
    }

    private function items(string $board, ItemState $state): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('i')
            ->from(RoadmapItem::class, 'i')
            ->where('i.board = :board')
            ->andWhere('i.state = :state')
            ->setParameter('board', $board)
            ->setParameter('state', $state->value);
    }

    private function links(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('l')->from(IdeaLink::class, 'l');
    }

    /**
     * Deletes the links that match, forgets those the unit of work holds, and returns how many were deleted.
     *
     * @param array<string, string> $parameters
     */
    private function deleteLinks(string $where, array $parameters): int
    {
        $query = $this->entityManager->createQueryBuilder()->delete(IdeaLink::class, 'x')->where($where);

        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value);
        }

        $deleted = $query->getQuery()->execute();

        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[IdeaLink::class] ?? [] as $link) {
            $this->entityManager->detach($link);
        }

        return \is_int($deleted) ? $deleted : 0;
    }

    /**
     * @param class-string $class
     */
    private function update(string $class, string $field, string $from, string $to): int
    {
        $changed = $this->entityManager->createQueryBuilder()
            ->update($class, 'x')
            ->set(\sprintf('x.%s', $field), ':to')
            ->where(\sprintf('x.%1$s = :from AND LENGTH(x.%1$s) = LENGTH(:from)', $field))
            ->setParameter('to', $to)
            ->setParameter('from', $from)
            ->getQuery()
            ->execute();

        return \is_int($changed) ? $changed : 0;
    }
}
