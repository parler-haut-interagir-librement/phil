<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Throwable;

/**
 * The series in Doctrine: each write is flushed before the method returns, within the transaction of `transactional()`
 * when one runs, and the listings sort and filter in SQL on the indexed columns. A transaction is undone by the
 * connection, so that a refusal leaves the entity manager open: `wrapInTransaction()` would close it at each refusal,
 * and the next request on it would fail.
 *
 * A member is compared with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineSeriesRepository implements SeriesRepositoryInterface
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
    public function findSeries(string $id): ?Series
    {
        return $this->entityManager->find(Series::class, $id);
    }

    #[Override]
    public function saveSeries(Series $series): void
    {
        $this->entityManager->persist($series);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeSeries(Series $series): void
    {
        $id = $series->id();

        $this->transactional(function () use ($series, $id): void {
            $this->entityManager->flush();

            foreach ([Entry::class, Season::class, SeriesStart::class] as $class) {
                $this->entityManager->createQueryBuilder()->delete($class, 'o')->where('o.seriesId = :series')->setParameter('series', $id)->getQuery()->execute();
            }

            $this->entityManager->remove($series);
        });

        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap() as $objects) {
            foreach ($objects as $object) {
                if (($object instanceof Entry || $object instanceof Season || $object instanceof SeriesStart) && $object->seriesId() === $id) {
                    $this->entityManager->detach($object);
                }
            }
        }
    }

    #[Override]
    public function findSeason(string $id): ?Season
    {
        return $this->entityManager->find(Season::class, $id);
    }

    #[Override]
    public function seasons(string $seriesId): array
    {
        /** @var list<Season> */
        return $this->entityManager->getRepository(Season::class)->findBy(['seriesId' => $seriesId], ['position' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function countSeasons(string $seriesId): int
    {
        return $this->entityManager->getRepository(Season::class)->count(['seriesId' => $seriesId]);
    }

    #[Override]
    public function saveSeason(Season $season): void
    {
        $this->entityManager->persist($season);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeSeason(Season $season): void
    {
        $this->entityManager->remove($season);
        $this->entityManager->flush();
    }

    #[Override]
    public function findEntry(string $id): ?Entry
    {
        return $this->entityManager->find(Entry::class, $id);
    }

    #[Override]
    public function findEntryByTarget(string $seriesId, Target $target): ?Entry
    {
        return $this->entityManager->getRepository(Entry::class)->findOneBy(['seriesId' => $seriesId, 'targetType' => $target->type, 'targetId' => $target->id]);
    }

    #[Override]
    public function entries(string $seriesId): array
    {
        /** @var list<Entry> */
        return $this->entityManager->getRepository(Entry::class)->findBy(['seriesId' => $seriesId], ['position' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function countEntries(string $seriesId): int
    {
        return $this->entityManager->getRepository(Entry::class)->count(['seriesId' => $seriesId]);
    }

    #[Override]
    public function entriesOf(Target $target): array
    {
        /** @var list<Entry> */
        return $this->entityManager->getRepository(Entry::class)->findBy(['targetType' => $target->type, 'targetId' => $target->id], ['seriesId' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function saveEntry(Entry $entry): void
    {
        $this->entityManager->persist($entry);
        $this->entityManager->flush();
    }

    #[Override]
    public function removeEntry(Entry $entry): void
    {
        $this->entityManager->remove($entry);
        $this->entityManager->flush();
    }

    #[Override]
    public function findStart(string $member, string $seriesId): ?SeriesStart
    {
        $start = $this->entityManager->getRepository(SeriesStart::class)->findOneBy(['member' => $member, 'seriesId' => $seriesId]);

        return $start?->member() === $member ? $start : null;
    }

    #[Override]
    public function saveStart(SeriesStart $start): void
    {
        $this->entityManager->persist($start);
        $this->entityManager->flush();
    }

    #[Override]
    public function findReading(string $member, Target $target): ?Reading
    {
        $reading = $this->entityManager->getRepository(Reading::class)->findOneBy(['member' => $member, 'targetType' => $target->type, 'targetId' => $target->id]);

        return $reading?->member() === $member ? $reading : null;
    }

    #[Override]
    public function saveReading(Reading $reading): void
    {
        $this->entityManager->persist($reading);
        $this->entityManager->flush();
    }

    /**
     * One query, the readings joined to the entries of the series on their target: a target appears once in a series,
     * so a reading comes once.
     */
    #[Override]
    public function readingsIn(string $member, string $seriesId): array
    {
        /** @var list<Reading> */
        return $this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(Reading::class, 'r')
            ->from(Entry::class, 'e')
            ->where('e.seriesId = :series')
            ->andWhere('r.member = :member AND LENGTH(r.member) = LENGTH(:member)')
            ->andWhere('r.targetType = e.targetType')
            ->andWhere('r.targetId = e.targetId')
            ->setParameter('series', $seriesId)
            ->setParameter('member', $member)
            ->orderBy('r.targetType')
            ->addOrderBy('r.targetId')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function startsOf(string $member): array
    {
        /** @var list<SeriesStart> */
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(SeriesStart::class, 's')
            ->where('s.member = :member AND LENGTH(s.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->orderBy('s.startedAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function readingsOf(string $member): array
    {
        /** @var list<Reading> */
        return $this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(Reading::class, 'r')
            ->where('r.member = :member AND LENGTH(r.member) = LENGTH(:member)')
            ->setParameter('member', $member)
            ->orderBy('r.readAt', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function forget(string $member): int
    {
        $removed = $this->transactional(function () use ($member): int {
            $this->entityManager->flush();
            $removed = 0;

            foreach ([SeriesStart::class, Reading::class] as $class) {
                $count = $this->entityManager->createQueryBuilder()->delete($class, 'o')->where('o.member = :member AND LENGTH(o.member) = LENGTH(:member)')->setParameter('member', $member)->getQuery()->execute();
                $removed += \is_int($count) ? $count : 0;
            }

            return $removed;
        });

        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap() as $objects) {
            foreach ($objects as $object) {
                if (($object instanceof SeriesStart || $object instanceof Reading) && $object->member() === $member) {
                    $this->entityManager->detach($object);
                }
            }
        }

        return $removed;
    }
}
