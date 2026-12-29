<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Phil\EditorialCalendarBundle\Domain\Exception\EditorialCalendarBundleException;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Throwable;

/**
 * Work on the calendar in one transaction, its rows read again under their write lock: a batch always before its items,
 * and the items in the order of their identifiers, so that two changes never wait for each other.
 *
 * @internal
 */
final readonly class LockedCalendar
{
    /** The times the rows are read, the first one included. */
    private const int MAX_ATTEMPTS = 5;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Reads the rows under their lock, changes them, then saves. A refusal lets go of the entities of the calendar, so
     * that a change half made is never saved later; any other failure, which may come from a publisher, lets go of
     * everything.
     *
     * A lock lost to another change has the rows read again in a new transaction: MariaDB, from 11.6.2 on, refuses with
     * its error 1020, which DBAL gives as a deadlock, a row changed since the transaction's first read. The change
     * itself never runs twice, since a publisher may have sent something. Inside a transaction already open, only its
     * owner can begin again.
     *
     * @template TRows of array
     * @template T
     *
     * @param Closure(): TRows  $read
     * @param Closure(TRows): T $change
     *
     * @return T
     */
    public function run(Closure $read, Closure $change): mixed
    {
        $connection = $this->entityManager->getConnection();
        $isOwner = !$connection->isTransactionActive();

        for ($attempt = 1;; ++$attempt) {
            $locked = false;

            try {
                return $connection->transactional(function () use ($read, $change, &$locked): mixed {
                    $rows = $read();
                    $locked = true;
                    $result = $change($rows);
                    $this->entityManager->flush();

                    return $result;
                });
            } catch (EditorialCalendarBundleException $refused) {
                $this->forget();

                throw $refused;
            } catch (Throwable $failed) {
                if ($failed instanceof DeadlockException && $isOwner && !$locked && $attempt < self::MAX_ATTEMPTS) {
                    continue;
                }

                $this->entityManager->clear();

                throw $failed;
            }
        }
    }

    public function batch(string $id): ?EditorialBatch
    {
        return $this->rows(EditorialBatch::class, 'id', $id)[0] ?? null;
    }

    public function item(string $id): ?EditorialItem
    {
        return $this->rows(EditorialItem::class, 'id', $id)[0] ?? null;
    }

    /**
     * @return list<EditorialItem>
     */
    public function itemsOf(string $batch): array
    {
        $items = $this->rows(EditorialItem::class, 'batch', $batch);
        usort($items, static fn (EditorialItem $first, EditorialItem $second): int => [$first->batchPlace(), $first->id] <=> [$second->batchPlace(), $second->id]);

        return $items;
    }

    /**
     * A query, where `find()` hands back an entity already loaded even when its row was deleted since.
     *
     * @template T of EditorialBatch|EditorialItem
     *
     * @param class-string<T> $class
     * @param 'batch'|'id'    $field
     *
     * @return list<T>
     */
    private function rows(string $class, string $field, string $value): array
    {
        /** @var list<T> */
        return $this->entityManager->createQueryBuilder()
            ->select('row')
            ->from($class, 'row')
            ->where('row.'.$field.' = :value')
            ->setParameter('value', strtolower($value))
            ->orderBy('row.id', 'ASC')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();
    }

    private function forget(): void
    {
        foreach ([EditorialItem::class, EditorialBatch::class] as $class) {
            foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[$class] ?? [] as $entity) {
                $this->entityManager->detach($entity);
            }
        }
    }
}
