<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Doctrine;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\EditorialCalendar;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Domain\CalendarWindow;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\DueEntry;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Exception\NotFound;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;

/**
 * The calendar, in the tables `phil_editorial_item` and `phil_editorial_batch`.
 */
final readonly class DoctrineCalendarRepository implements CalendarRepository
{
    private const array PENDING = [ItemState::Idea->value, ItemState::Drafting->value, ItemState::Ready->value, ItemState::Scheduled->value];

    private LockedCalendar $locked;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
        $this->locked = new LockedCalendar($entityManager);
    }

    #[Override]
    public function add(EditorialItem $item): void
    {
        $this->entityManager->persist($item);
        $this->entityManager->flush();
    }

    #[Override]
    public function item(string $id): ?EditorialItem
    {
        return $this->entityManager->find(EditorialItem::class, strtolower($id));
    }

    #[Override]
    public function batch(string $id): ?EditorialBatch
    {
        return $this->entityManager->find(EditorialBatch::class, strtolower($id));
    }

    #[Override]
    public function itemsOf(string $batch): array
    {
        return $this->entityManager->getRepository(EditorialItem::class)->findBy(['batch' => strtolower($batch)], ['batchPlace' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function between(DateTimeImmutable $from, DateTimeImmutable $to, int $limit): CalendarWindow
    {
        /** @var list<EditorialItem> $alone */
        $alone = $this->within(EditorialItem::class, $from, $to, $limit)
            ->andWhere('row.batch IS NULL')
            ->andWhere('row.state <> :withdrawn')
            ->setParameter('withdrawn', ItemState::Withdrawn->value)
            ->getQuery()
            ->getResult();
        /** @var list<EditorialBatch> $batches */
        $batches = $this->within(EditorialBatch::class, $from, $to, $limit)->getQuery()->getResult();
        $truncated = \count($alone) > $limit || \count($batches) > $limit;
        [$alone, $batches] = [\array_slice($alone, 0, $limit), \array_slice($batches, 0, $limit)];
        $items = [...$alone, ...$this->itemsOfAll(array_map(static fn (EditorialBatch $batch): string => $batch->id, $batches))];
        $members = [];
        $revisions = [];

        foreach ($items as $item) {
            $revisions[$item->id] = $item->revision();

            if (null !== $item->batch()) {
                $members[$item->batch()][] = $item->id;
            }
        }

        $planned = [];

        foreach ($batches as $batch) {
            if (isset($members[$batch->id])) {
                $planned[] = $batch->of($members[$batch->id]);
            }
        }

        return new CalendarWindow(EditorialCalendar::of(array_map(static fn (EditorialItem $item): PlannedItem => $item->item(), $items), $planned), $revisions, $truncated);
    }

    #[Override]
    public function unplaced(int $limit, int $offset = 0): array
    {
        /** @var list<EditorialItem> */
        return $this->withoutPlace()->select('row')->orderBy('row.id', 'ASC')->setMaxResults($limit)->setFirstResult($offset)->getQuery()->getResult();
    }

    #[Override]
    public function countUnplaced(): int
    {
        return (int) $this->withoutPlace()->select('COUNT(row.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function openBatches(int $limit, int $offset = 0): array
    {
        /** @var list<EditorialBatch> */
        return $this->stillOpen()
            ->select('batch')
            // Where nulls sort depends on the database.
            ->addSelect('CASE WHEN batch.publishAt IS NULL THEN 1 ELSE 0 END AS HIDDEN byHand')
            ->orderBy('byHand', 'ASC')
            ->addOrderBy('batch.publishAt', 'ASC')
            ->addOrderBy('batch.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countOpenBatches(): int
    {
        return (int) $this->stillOpen()->select('COUNT(batch.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function changeItem(string $id, Closure $change): EditorialItem
    {
        // Before the transaction, whose first read sets the snapshot that a lock is refused against on MariaDB.
        $batchId = $this->batchOf($id);

        return $this->locked->run(function () use ($id, $batchId): array {
            $batch = null === $batchId ? null : $this->locked->batch($batchId);
            $members = $batch instanceof EditorialBatch ? $this->locked->itemsOf($batch->id) : [];
            $item = $this->locked->item($id) ?? throw NotFound::item();

            if ($item->batch() !== $batch?->id) {
                throw InputRefused::because(Refusal::Stale);
            }

            return [$item, $batch, $members];
        }, static function (array $rows) use ($change): EditorialItem {
            $change(...$rows);

            return $rows[0];
        });
    }

    #[Override]
    public function changeBatch(string $id, Closure $change): EditorialBatch
    {
        return $this->locked->run(fn (): array => [
            $this->locked->batch($id) ?? throw NotFound::batch(),
            $this->locked->itemsOf($id),
        ], static function (array $rows) use ($change): EditorialBatch {
            $change(...$rows);

            return $rows[0];
        });
    }

    #[Override]
    public function join(string $item, EditorialBatch|string $batch, Closure $join): EditorialItem
    {
        return $this->locked->run(function () use ($item, $batch): array {
            $joined = $batch instanceof EditorialBatch ? $batch : $this->locked->batch($batch) ?? throw NotFound::batch();
            $members = $batch instanceof EditorialBatch ? [] : $this->locked->itemsOf($joined->id);

            return [$this->locked->item($item) ?? throw NotFound::item(), $joined, $members];
        }, function (array $rows) use ($join): EditorialItem {
            [$entity, $joined] = $rows;
            $join(...$rows);
            $this->entityManager->persist($joined);

            return $entity;
        });
    }

    #[Override]
    public function removeItem(EditorialItem $item): void
    {
        $this->entityManager->remove($item);
    }

    #[Override]
    public function removeBatch(EditorialBatch $batch): void
    {
        $this->entityManager->remove($batch);
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $maxAttempts, int $limit): array
    {
        $items = $this->dueRows(EditorialItem::class, $now, $maxAttempts, $limit)
            ->andWhere('row.batch IS NULL')
            ->andWhere('row.state = :scheduled')
            ->setParameter('scheduled', ItemState::Scheduled->value);
        $batches = $this->dueRows(EditorialBatch::class, $now, $maxAttempts, $limit)
            ->andWhere('EXISTS (SELECT part.id FROM '.EditorialItem::class.' part WHERE part.batch = row.id)')
            ->andWhere('NOT EXISTS (SELECT other.id FROM '.EditorialItem::class.' other WHERE other.batch = row.id AND other.state <> :scheduled)')
            ->setParameter('scheduled', ItemState::Scheduled->value);
        $due = [...$this->entries($batches, true), ...$this->entries($items, false)];
        usort($due, static fn (DueEntry $first, DueEntry $second): int => [$first->at, !$first->batch, $first->id] <=> [$second->at, !$second->batch, $second->id]);

        return \array_slice($due, 0, $limit);
    }

    #[Override]
    public function recordFailure(DueEntry $entry): void
    {
        $this->entityManager->clear();
        // On the connection: a failed flush has closed the entity manager.
        $this->entityManager->getConnection()->executeStatement(
            \sprintf('UPDATE %s SET attempts = attempts + 1 WHERE id = ?', $entry->batch ? EditorialBatch::TABLE : EditorialItem::TABLE),
            [$entry->id],
        );
    }

    #[Override]
    public function isUsable(): bool
    {
        return $this->entityManager->isOpen();
    }

    #[Override]
    public function ofAuthor(AuthorId $author, int $limit, ?string $after = null): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('row')
            ->from(EditorialItem::class, 'row')
            ->where('row.author = :author')
            ->setParameter('author', $author->value)
            ->orderBy('row.id', 'ASC')
            ->setMaxResults($limit);

        if (null !== $after) {
            $query->andWhere('row.id > :after')->setParameter('after', $after);
        }

        /** @var list<EditorialItem> $items */
        $items = $query->getQuery()->getResult();

        return $items;
    }

    #[Override]
    public function replaceAuthor(AuthorId $author, AuthorId $by): void
    {
        $after = null;

        do {
            $items = $this->ofAuthor($author, 100, $after);
            $ids = [];

            foreach ($items as $item) {
                $after = $item->id;

                // The collation of the database may have matched another case of the identifier: another account.
                if ($item->item()->author->equals($author)) {
                    $ids[] = $item->id;
                }

                $this->entityManager->detach($item);
            }

            if ([] !== $ids) {
                $this->entityManager->createQuery('UPDATE '.EditorialItem::class.' row SET row.author = :by, row.revision = row.revision + 1 WHERE row.id IN (:ids) AND row.author = :author')
                    ->setParameter('by', $by->value)
                    ->setParameter('ids', $ids)
                    ->setParameter('author', $author->value)
                    ->execute();
            }
        } while (100 === \count($items));
    }

    private function batchOf(string $id): ?string
    {
        /** @var list<string|null> $batches */
        $batches = $this->entityManager->createQueryBuilder()
            ->select('row.batch')
            ->from(EditorialItem::class, 'row')
            ->where('row.id = :id')
            ->setParameter('id', strtolower($id))
            ->getQuery()
            ->getSingleColumnResult();

        return $batches[0] ?? null;
    }

    /**
     * @param list<string> $batches
     *
     * @return list<EditorialItem>
     */
    private function itemsOfAll(array $batches): array
    {
        $items = [];

        foreach (array_chunk($batches, 500) as $some) {
            $items = [...$items, ...$this->entityManager->getRepository(EditorialItem::class)->findBy(['batch' => $some], ['batchPlace' => 'ASC', 'id' => 'ASC'])];
        }

        return $items;
    }

    /**
     * @param class-string<EditorialBatch|EditorialItem> $class
     */
    private function within(string $class, DateTimeImmutable $from, DateTimeImmutable $to, int $limit): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('row')
            ->from($class, 'row')
            ->where('row.publishAt >= :from')
            ->andWhere('row.publishAt < :to')
            ->setParameter('from', $from, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIME_UTC_IMMUTABLE)
            ->orderBy('row.publishAt', 'ASC')
            ->addOrderBy('row.id', 'ASC')
            ->setMaxResults($limit + 1);
    }

    /**
     * @param class-string<EditorialBatch|EditorialItem> $class
     */
    private function dueRows(string $class, DateTimeImmutable $now, int $maxAttempts, int $limit): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('row.id', 'row.publishAt', 'row.attempts')
            ->from($class, 'row')
            ->where('row.publishAt <= :now')
            ->andWhere('row.attempts < :max')
            ->setParameter('now', $now, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('max', $maxAttempts)
            ->orderBy('row.publishAt', 'ASC')
            ->addOrderBy('row.id', 'ASC')
            ->setMaxResults($limit);
    }

    /**
     * @return list<DueEntry>
     */
    private function entries(QueryBuilder $query, bool $batch): array
    {
        /** @var list<array{id: string, publishAt: DateTimeImmutable, attempts: int}> $rows */
        $rows = $query->getQuery()->getArrayResult();

        return array_map(static fn (array $row): DueEntry => new DueEntry($row['id'], $batch, $row['publishAt'], $row['attempts']), $rows);
    }

    private function withoutPlace(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->from(EditorialItem::class, 'row')
            ->where('row.publishAt IS NULL')
            ->andWhere('row.batch IS NULL')
            ->andWhere('row.state IN (:pending)')
            ->setParameter('pending', self::PENDING);
    }

    private function stillOpen(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->from(EditorialBatch::class, 'batch')
            ->where('EXISTS (SELECT item.id FROM '.EditorialItem::class.' item WHERE item.batch = batch.id AND item.state IN (:pending))')
            ->setParameter('pending', self::PENDING);
    }
}
