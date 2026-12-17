<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\MediaBundle\Domain\Model\DerivedFilesDeletion;
use Phil\MediaBundle\Domain\Repository\DerivedFilesDeletionRepository;

/**
 * The deletions of derived files owed, in the table `phil_media_derived_deletion`.
 */
final readonly class DoctrineDerivedFilesDeletionRepository implements DerivedFilesDeletionRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function request(string $mediaId, DateTimeImmutable $at): void
    {
        $deletion = $this->entityManager->find(DerivedFilesDeletion::class, $mediaId);

        if ($deletion instanceof DerivedFilesDeletion) {
            $deletion->restart($at);
        } else {
            $this->entityManager->persist(DerivedFilesDeletion::requested($mediaId, $at));
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function failed(string $mediaId, DateTimeImmutable $at, string $failure): void
    {
        $deletion = $this->entityManager->find(DerivedFilesDeletion::class, $mediaId);

        if ($deletion instanceof DerivedFilesDeletion) {
            $deletion->failed($at, $failure);
            $this->entityManager->flush();
        }
    }

    #[Override]
    public function done(string $mediaId): void
    {
        $deletion = $this->entityManager->find(DerivedFilesDeletion::class, $mediaId);

        if ($deletion instanceof DerivedFilesDeletion) {
            $this->entityManager->remove($deletion);
            $this->entityManager->flush();
        }
    }

    #[Override]
    public function due(DateTimeImmutable $before, int $limit): array
    {
        /** @var list<DerivedFilesDeletion> */
        return $this->entityManager->createQueryBuilder()
            ->select('deletion')
            ->from(DerivedFilesDeletion::class, 'deletion')
            ->where('deletion.triedAt < :before')
            ->orderBy('deletion.triedAt', 'ASC')
            ->addOrderBy('deletion.mediaId', 'ASC')
            ->setParameter('before', $before->setTimezone(new DateTimeZone('UTC')), 'datetime_immutable')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
