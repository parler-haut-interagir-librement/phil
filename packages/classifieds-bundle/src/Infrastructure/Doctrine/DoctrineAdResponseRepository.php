<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\ClassifiedsBundle\Domain\Contract\AdResponseRepository;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownResponse;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use SortDirection;

final readonly class DoctrineAdResponseRepository implements AdResponseRepository
{
    private const array OPEN = [ResponseStatus::Pending->value, ResponseStatus::Accepted->value];

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function add(Response $response): bool
    {
        if ($this->current($response->id) instanceof AdResponse) {
            return false;
        }

        $ad = $this->entityManager->find(Ad::class, $response->listing->value) ?? throw UnknownAd::withId($response->listing);
        $this->entityManager->persist(AdResponse::send($response->id, $ad, $response->respondent, $response->sentAt));

        return true;
    }

    #[Override]
    public function save(Response $response): void
    {
        $kept = $this->get($response->id) ?? throw UnknownResponse::withId($response->id);
        $kept->follow($response);
    }

    #[Override]
    public function get(ResponseId $id): ?AdResponse
    {
        return $this->entityManager->find(AdResponse::class, $id->value);
    }

    #[Override]
    public function current(ResponseId $id): ?AdResponse
    {
        // A query, not `find()`, which gives back a response already read even once its row is deleted.
        return $this->responses($this->all()
            ->where('r.id = :id')
            ->setParameter('id', $id->value)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true))[0] ?? null;
    }

    #[Override]
    public function countOpen(ListingId $listing): int
    {
        return $this->count($listing, self::OPEN);
    }

    #[Override]
    public function hasOpen(ListingId $listing, MemberId $respondent): bool
    {
        return null !== $this->entityManager->getRepository(AdResponse::class)->findOneBy(['ad' => $listing->value, 'openRespondent' => $respondent->value]);
    }

    #[Override]
    public function ofAd(ListingId $ad, int $limit, int $offset): array
    {
        return $this->responses($this->ofListing($ad)
            ->orderBy('r.sentAt', SortDirection::Descending)
            ->addOrderBy('r.id', SortDirection::Ascending)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery());
    }

    #[Override]
    public function pending(ListingId $ad): array
    {
        return $this->responses($this->ofListing($ad)
            ->andWhere('r.status = :pending')
            ->setParameter('pending', ResponseStatus::Pending->value)
            ->orderBy('r.sentAt', SortDirection::Ascending)
            ->addOrderBy('r.id', SortDirection::Ascending)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true));
    }

    #[Override]
    public function countPending(ListingId $ad): int
    {
        return $this->count($ad, [ResponseStatus::Pending->value]);
    }

    #[Override]
    public function ofRespondent(MemberId $respondent, int $limit, int $offset): array
    {
        return $this->responses($this->all()
            ->addSelect('a')
            ->join('r.ad', 'a')
            ->where('r.respondent = :respondent')
            ->setParameter('respondent', $respondent->value)
            ->orderBy('r.sentAt', SortDirection::Descending)
            ->addOrderBy('r.id', SortDirection::Ascending)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery());
    }

    #[Override]
    public function hasAccepted(ListingId $ad, MemberId $respondent): bool
    {
        return null !== $this->entityManager->getRepository(AdResponse::class)->findOneBy(['ad' => $ad->value, 'openRespondent' => $respondent->value, 'status' => ResponseStatus::Accepted]);
    }

    #[Override]
    public function hasMadeContact(MemberId $member): bool
    {
        return [] !== $this->all()
            ->where('r.acceptedAt IS NOT NULL')
            ->andWhere('r.author = :member OR r.respondent = :member')
            ->setParameter('member', $member->value)
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function removeOfRespondent(MemberId $respondent): void
    {
        foreach ($this->entityManager->getRepository(AdResponse::class)->findBy(['respondent' => $respondent->value]) as $response) {
            $this->entityManager->remove($response);
        }

        $this->entityManager->flush();
    }

    /**
     * @param list<string> $statuses
     */
    private function count(ListingId $ad, array $statuses): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(AdResponse::class, 'r')
            ->where('r.ad = :ad')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('ad', $ad->value)
            ->setParameter('statuses', $statuses)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function ofListing(ListingId $ad): QueryBuilder
    {
        return $this->all()->where('r.ad = :ad')->setParameter('ad', $ad->value);
    }

    private function all(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('r')->from(AdResponse::class, 'r');
    }

    /**
     * @param Query<mixed, mixed> $query
     *
     * @return list<AdResponse>
     */
    private function responses(Query $query): array
    {
        /** @var list<AdResponse> */
        return $query->getResult();
    }
}
