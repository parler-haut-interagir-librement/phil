<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\AvailabilityBundle\Application\Exception\AbsenceConflict;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\AvailabilityBundle\Domain\ValueObject\ListedAbsence;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;
use SortDirection;

/**
 * The absences with Doctrine. Moments are compared as `datetime_utc_immutable`, the type of their columns.
 */
final readonly class DoctrineAbsenceRepository implements AbsenceRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(AbsenceId $id): ?StoredAbsence
    {
        /** @var ?StoredAbsence */
        return $this->fresh($id)->getOneOrNullResult();
    }

    /**
     * Without the lock, MariaDB 11.8 gives up the whole transaction of the second of two changes (its error 1020,
     * `innodb_snapshot_isolation`), before Doctrine compares their versions.
     */
    #[Override]
    public function hold(AbsenceId $id): ?StoredAbsence
    {
        /** @var ?StoredAbsence */
        return $this->fresh($id)->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
    }

    /**
     * @throws AbsenceConflict when another request changed it first
     */
    #[Override]
    public function save(StoredAbsence $absence): void
    {
        $this->entityManager->persist($absence);

        try {
            $this->entityManager->flush();
        } catch (OptimisticLockException) {
            throw AbsenceConflict::of($absence->id());
        }
    }

    #[Override]
    public function remove(StoredAbsence $absence): void
    {
        $this->entityManager->remove($absence);
        $this->entityManager->flush();
    }

    #[Override]
    public function page(?array $resources, DateTimeImmutable $now, bool $past, int $offset, int $limit): array
    {
        // Holds are counted as `ReservationRepository::holding()` reads them.
        $overlapped = 'SELECT COUNT(r.id) FROM '.Reservation::class.' r WHERE r.resource = a.resource AND r.startsAt < a.endsAt AND r.endsAt > a.startsAt AND (r.status = :confirmed OR (r.status = :held AND r.holdExpiresAt > :now))';
        $direction = $past ? SortDirection::Descending : SortDirection::Ascending;

        /** @var list<array{absence: StoredAbsence, overlapped: int|string}> $rows */
        $rows = $this->listed($resources, $now, $past)
            ->select('a AS absence', 'resource', 'other', '('.$overlapped.') AS overlapped')
            ->join('a.resource', 'resource')
            ->leftJoin('a.forwardTo', 'other')
            ->orderBy('a.startsAt', $direction)
            ->addOrderBy('a.id', $direction)
            ->setParameter('confirmed', ReservationStatus::Confirmed->value)
            ->setParameter('held', ReservationStatus::Held->value)
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): ListedAbsence => new ListedAbsence($row['absence'], (int) $row['overlapped']), $rows);
    }

    #[Override]
    public function count(?array $resources, DateTimeImmutable $now, bool $past): int
    {
        return (int) $this->listed($resources, $now, $past)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function between(DateTimeImmutable $from, DateTimeImmutable $until, int $limit): array
    {
        /** @var list<StoredAbsence> */
        return $this->entityManager->createQuery('SELECT a, resource FROM '.StoredAbsence::class.' a JOIN a.resource resource WHERE a.startsAt < :until AND a.endsAt > :from ORDER BY a.startsAt ASC, a.id ASC')
            ->setParameter('from', $from, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIME_UTC_IMMUTABLE)
            ->setMaxResults($limit)
            ->getResult();
    }

    #[Override]
    public function of(array $resources): array
    {
        if ([] === $resources) {
            return [];
        }

        /** @var list<StoredAbsence> */
        return $this->entityManager->createQuery('SELECT a, resource FROM '.StoredAbsence::class.' a JOIN a.resource resource WHERE a.resource IN (:resources) ORDER BY a.startsAt ASC, a.id ASC')
            ->setParameter('resources', $resources)
            ->getResult();
    }

    #[Override]
    public function forget(array $resources): void
    {
        if ([] === $resources) {
            return;
        }

        $this->entityManager->createQuery('DELETE FROM '.StoredAbsence::class.' a WHERE a.resource IN (:resources)')
            ->setParameter('resources', $resources)
            ->execute();
        // The version too: a form opened before must not name them again.
        $this->entityManager->createQuery('UPDATE '.StoredAbsence::class.' a SET a.forwardTo = NULL, a.version = a.version + 1 WHERE a.forwardTo IN (:resources)')
            ->setParameter('resources', $resources)
            ->execute();
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        /** @var int */
        return $this->entityManager->createQuery('DELETE FROM '.StoredAbsence::class.' a WHERE a.endsAt < :before')
            ->setParameter('before', $before, Types::DATETIME_UTC_IMMUTABLE)
            ->execute();
    }

    /**
     * @param ?list<string> $resources
     */
    private function listed(?array $resources, DateTimeImmutable $now, bool $past): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->from(StoredAbsence::class, 'a')
            ->where($past ? 'a.endsAt <= :now' : 'a.endsAt > :now')
            ->setParameter('now', $now, Types::DATETIME_UTC_IMMUTABLE);

        if (null !== $resources) {
            // An empty list matches nothing, and `IN ()` is not SQL.
            [] === $resources ? $query->andWhere('1 = 0') : $query->andWhere('a.resource IN (:resources)')->setParameter('resources', $resources);
        }

        return $query;
    }

    /**
     * @return Query<null, StoredAbsence>
     */
    private function fresh(AbsenceId $id): Query
    {
        return $this->entityManager->createQuery('SELECT a FROM '.StoredAbsence::class.' a WHERE a.id = :id')
            ->setParameter('id', $id, AbsenceId::class)
            ->setHint(Query::HINT_REFRESH, true);
    }
}
