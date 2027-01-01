<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Override;
use Phil\DirectoryBundle\Domain\Enum\ClaimStatus;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Repository\ClaimRepository;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;

/**
 * `ClaimRepository` on the Doctrine ORM.
 */
final readonly class DoctrineClaimRepository implements ClaimRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(ClaimId $id): ?ListingClaim
    {
        return $this->entityManager->find(ListingClaim::class, $id);
    }

    #[Override]
    public function of(ListingId $listing, string $claimant): ?ListingClaim
    {
        return $this->entityManager->getRepository(ListingClaim::class)->findOneBy(['listing' => $listing, 'claimant' => $claimant], ['askedAt' => 'DESC', 'id' => 'DESC']);
    }

    #[Override]
    public function waiting(string $genre, int $limit): array
    {
        /** @var list<ListingClaim> $claims */
        $claims = $this->entityManager->createQueryBuilder()
            ->select('claim')
            ->from(ListingClaim::class, 'claim')
            ->join(Listing::class, 'listing', Join::ON, 'listing.id = claim.listing')
            ->where('claim.status = :status')
            ->andWhere('listing.genre = :genre')
            ->orderBy('claim.askedAt')
            ->addOrderBy('claim.id')
            ->setParameter('status', ClaimStatus::Pending)
            ->setParameter('genre', $genre)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $claims;
    }

    #[Override]
    public function answered(string $genre, DateTimeImmutable $after, int $limit): array
    {
        /** @var list<ListingClaim> $claims */
        $claims = $this->entityManager->createQueryBuilder()
            ->select('claim')
            ->from(ListingClaim::class, 'claim')
            ->join(Listing::class, 'listing', Join::ON, 'listing.id = claim.listing')
            ->where('claim.decidedAt > :after')
            ->andWhere('listing.genre = :genre')
            ->orderBy('claim.decidedAt', 'DESC')
            ->addOrderBy('claim.id', 'DESC')
            ->setParameter('after', $after, 'datetime_utc_immutable')
            ->setParameter('genre', $genre)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $claims;
    }

    #[Override]
    public function forgetAnswered(DateTimeImmutable $until): int
    {
        $changed = $this->entityManager->createQueryBuilder()
            ->update(ListingClaim::class, 'claim')
            ->set('claim.proof', 'NULL')
            ->set('claim.reason', 'NULL')
            ->where('claim.decidedAt <= :until')
            ->andWhere('claim.proof IS NOT NULL')
            ->setParameter('until', $until, 'datetime_utc_immutable')
            ->getQuery()
            ->execute();

        return \is_int($changed) ? $changed : 0;
    }

    #[Override]
    public function countWaiting(string $claimant): int
    {
        return $this->entityManager->getRepository(ListingClaim::class)->count(['claimant' => $claimant, 'status' => ClaimStatus::Pending]);
    }

    #[Override]
    public function refresh(ListingClaim $claim): void
    {
        $this->entityManager->refresh($claim);
    }

    #[Override]
    public function add(ListingClaim $claim): void
    {
        $this->entityManager->persist($claim);
    }

    #[Override]
    public function remove(ListingClaim $claim): void
    {
        $this->entityManager->remove($claim);
    }
}
