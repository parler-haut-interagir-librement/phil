<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Exception\ConcurrentChange;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\MemberId;
use SortDirection;
use Throwable;

final readonly class DoctrineAdRepository implements AdRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function add(Ad $ad): void
    {
        $this->entityManager->persist($ad);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            throw ConcurrentChange::meanwhile($uniqueConstraintViolationException);
        }
    }

    #[Override]
    public function get(ListingId $id): ?Ad
    {
        return $this->entityManager->find(Ad::class, $id->value);
    }

    /**
     * The transaction is held here rather than by `wrapInTransaction()`, which closes the entity manager on any
     * exception: a transition refused by the ad's rules is an ordinary answer, and the page still has to be rendered.
     *
     * The ad is read by a query, not by `find()`, which gives back an ad already read even once its row is deleted.
     */
    #[Override]
    public function change(ListingId $id, callable $change): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $ad = $this->entityManager->createQueryBuilder()
                ->select('a')
                ->from(Ad::class, 'a')
                ->where('a.id = :id')
                ->setParameter('id', $id->value)
                ->getQuery()
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->setHint(Query::HINT_REFRESH, true)
                ->getOneOrNullResult();
            $result = $change($ad instanceof Ad ? $ad : throw UnknownAd::withId($id));
            $this->entityManager->flush();
            $connection->commit();

            return $result;
        } catch (Throwable $throwable) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $throwable instanceof UniqueConstraintViolationException ? ConcurrentChange::meanwhile($throwable) : $throwable;
        }
    }

    #[Override]
    public function visible(ListingKind $kind, AdQuery $query, DateTimeImmutable $at, int $limit): array
    {
        $ads = $this->ofKind($kind, ListingStatus::Published)
            ->andWhere('a.expiresAt > :at')
            ->setParameter('at', $at, 'datetime_utc_immutable')
            ->orderBy('a.publishedAt', SortDirection::Descending)
            ->addOrderBy('a.id', SortDirection::Ascending)
            ->setMaxResults($limit);

        if (null !== $query->category) {
            $ads->andWhere('a.category = :category')->setParameter('category', $query->category);
        }

        if (null !== $query->event) {
            $ads->andWhere('a.eventId = :event')->setParameter('event', $query->event);
        }

        if ([] !== $query->prices) {
            $ads->andWhere('a.priceKind IN (:prices)')->setParameter('prices', $query->prices);
        }

        if (null !== $query->area) {
            $ads->andWhere($query->byMail ? 'a.areaKey = :area OR a.areaKey IS NULL' : 'a.areaKey = :area')->setParameter('area', $query->areaKey());
        } elseif (!$query->byMail) {
            $ads->andWhere('a.areaKey IS NOT NULL');
        }

        return $this->ads($ads);
    }

    #[Override]
    public function due(ListingKind $kind, DateTimeImmutable $at, DateTimeImmutable $remindBy, int $maxExtensions, int $limit): array
    {
        return $this->ads($this->ofKind($kind, ListingStatus::Published)
            ->andWhere('a.expiresAt <= :at OR (a.remindedAt IS NULL AND a.extensions < :extensions AND a.expiresAt <= :remind)')
            ->setParameter('at', $at, 'datetime_utc_immutable')
            ->setParameter('extensions', $maxExtensions)
            ->setParameter('remind', $remindBy, 'datetime_utc_immutable')
            ->orderBy('a.expiresAt', SortDirection::Ascending)
            ->addOrderBy('a.id', SortDirection::Ascending)
            ->setMaxResults($limit));
    }

    #[Override]
    public function awaitingReview(ListingKind $kind, int $limit, int $offset): array
    {
        return $this->ads($this->ofKind($kind, ListingStatus::PendingReview, ListingStatus::Hidden)
            ->orderBy('a.changedAt', SortDirection::Ascending)
            ->addOrderBy('a.id', SortDirection::Ascending)
            ->setMaxResults($limit)
            ->setFirstResult($offset));
    }

    #[Override]
    public function ofAuthor(ListingKind $kind, MemberId $author, int $limit, int $offset): array
    {
        return $this->ads($this->ofKind($kind)
            ->andWhere('a.author = :author')
            ->setParameter('author', $author->value)
            ->orderBy('a.createdAt', SortDirection::Descending)
            ->addOrderBy('a.id', SortDirection::Ascending)
            ->setMaxResults($limit)
            ->setFirstResult($offset));
    }

    #[Override]
    public function dormant(ListingKind $kind, DateTimeImmutable $before, int $limit): array
    {
        return $this->ads($this->ofKind($kind, ...Ad::DORMANT)
            ->andWhere('a.changedAt < :before')
            ->setParameter('before', $before, 'datetime_utc_immutable')
            ->orderBy('a.changedAt', SortDirection::Ascending)
            ->addOrderBy('a.id', SortDirection::Ascending)
            ->setMaxResults($limit));
    }

    /**
     * The responses leave with their ad whether or not the database enforces its foreign keys, and the entity manager
     * forgets them.
     */
    #[Override]
    public function remove(Ad ...$ads): void
    {
        if ([] === $ads) {
            return;
        }

        foreach ($this->entityManager->getRepository(AdResponse::class)->findBy(['ad' => $ads]) as $response) {
            $this->entityManager->remove($response);
        }

        foreach ($ads as $ad) {
            $this->entityManager->remove($ad);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function reportedBy(MemberId $member): array
    {
        // An underscore of the identifier is a wildcard here: the entity compares again.
        return array_values(array_filter($this->ads($this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Ad::class, 'a')
            ->where('a.reporters LIKE :reporter')
            ->setParameter('reporter', '% '.$member->value.' %')
            ->orderBy('a.id', SortDirection::Ascending)), static fn (Ad $ad): bool => $ad->isReportedBy($member->value)));
    }

    #[Override]
    public function forgetReporter(MemberId $member): int
    {
        $forgotten = 0;

        foreach ($this->reportedBy($member) as $reported) {
            try {
                // Under the lock of the ad: a report sent meanwhile by another member is kept.
                $forgotten += (int) $this->change(ListingId::of($reported->id), static fn (Ad $ad): bool => $ad->forgetReporter($member->value));
            } catch (UnknownAd) {
                // Deleted since it was read, and its reports with it.
            }
        }

        return $forgotten;
    }

    private function ofKind(ListingKind $kind, ListingStatus ...$statuses): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Ad::class, 'a')
            ->where('a.kind = :kind')
            ->setParameter('kind', $kind->value);

        return [] === $statuses ? $query : $query
            ->andWhere('a.status IN (:statuses)')
            ->setParameter('statuses', $statuses);
    }

    /**
     * @return list<Ad>
     */
    private function ads(QueryBuilder $query): array
    {
        /** @var list<Ad> */
        return $query->getQuery()->getResult();
    }
}
