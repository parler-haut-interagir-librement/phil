<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Domain\Visibility;

/**
 * Albums and photos in Doctrine, each write flushed before the method returns; listings sort in SQL on indexed
 * columns, and an album is removed with its photos in one transaction.
 */
final readonly class DoctrineGalleryRepository implements GalleryRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function album(string $id): ?Album
    {
        return $this->entityManager->find(Album::class, $id);
    }

    #[Override]
    public function photo(string $id): ?Photo
    {
        return $this->entityManager->find(Photo::class, $id);
    }

    #[Override]
    public function save(Album|Photo ...$objects): void
    {
        foreach ($objects as $object) {
            $this->entityManager->persist($object);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Album|Photo ...$objects): void
    {
        $this->entityManager->wrapInTransaction(function () use ($objects): void {
            foreach ($objects as $object) {
                if ($object instanceof Album) {
                    $this->entityManager->createQueryBuilder()
                        ->delete(Photo::class, 'p')
                        ->where('p.albumId = :album')
                        ->setParameter('album', $object->id())
                        ->getQuery()
                        ->execute();
                }

                $this->entityManager->remove($object);
            }
        });
    }

    #[Override]
    public function albumsOfEvent(string $eventId): array
    {
        /** @var list<Album> */
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Album::class, 'a')
            ->where('a.eventId = :event')
            ->setParameter('event', $eventId)
            ->orderBy('a.createdAt')
            ->addOrderBy('a.id')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function albums(array $visibilities, int $limit, int $offset): array
    {
        /** @var list<Album> */
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Album::class, 'a')
            ->where('a.visibility IN (:visibilities)')
            ->setParameter('visibilities', $this->values($visibilities), ArrayParameterType::STRING)
            ->orderBy('a.createdAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function ownedBy(string $owner): array
    {
        /** @var list<Album> */
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Album::class, 'a')
            ->where('a.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('a.createdAt', 'DESC')
            ->addOrderBy('a.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function photos(string $albumId, ?PhotoStatus $status, int $limit, int $offset): array
    {
        /** @var list<Photo> */
        return $this->ofAlbum($albumId, $status)
            ->select('p')
            ->orderBy('p.position')
            ->addOrderBy('p.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countPhotos(string $albumId, ?PhotoStatus $status): int
    {
        return (int) $this->ofAlbum($albumId, $status)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function nextPosition(string $albumId): int
    {
        $last = $this->ofAlbum($albumId, null)->select('MAX(p.position)')->getQuery()->getSingleScalarResult();

        return null === $last ? 0 : (int) $last + 1;
    }

    #[Override]
    public function gathered(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities, int $limit, int $offset): array
    {
        /** @var list<Photo> */
        return $this->gathering($photoIds, $takenFrom, $takenUntil, $visibilities)
            ->select('p')
            ->addSelect('CASE WHEN p.takenAt IS NULL THEN 1 ELSE 0 END AS HIDDEN undated')
            ->orderBy('undated')
            ->addOrderBy('p.takenAt')
            ->addOrderBy('p.id')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function countGathered(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities): int
    {
        return (int) $this->gathering($photoIds, $takenFrom, $takenUntil, $visibilities)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
    }

    #[Override]
    public function contributedBy(string $member): array
    {
        /** @var list<Photo> */
        return $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Photo::class, 'p')
            ->where('p.contributor = :member')
            ->setParameter('member', $member)
            ->orderBy('p.addedAt')
            ->addOrderBy('p.id')
            ->getQuery()
            ->getResult();
    }

    private function ofAlbum(string $albumId, ?PhotoStatus $status): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->from(Photo::class, 'p')
            ->where('p.albumId = :album')
            ->setParameter('album', $albumId);

        if ($status instanceof PhotoStatus) {
            $query->andWhere('p.status = :status')->setParameter('status', $status->value);
        }

        return $query;
    }

    /**
     * @param list<string>|null $photoIds|null $photoIds
     * @param list<Visibility>  $visibilities
     */
    private function gathering(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->from(Photo::class, 'p')
            ->innerJoin(Album::class, 'a', 'WITH', 'a.id = p.albumId')
            ->where('p.status = :published')
            ->andWhere('a.rule IS NULL')
            ->andWhere('a.visibility IN (:visibilities)')
            ->setParameter('published', PhotoStatus::Published->value)
            ->setParameter('visibilities', $this->values($visibilities), ArrayParameterType::STRING);

        if (null !== $photoIds) {
            $query->andWhere('p.id IN (:photos)')->setParameter('photos', $photoIds, ArrayParameterType::STRING);
        }

        if ($takenFrom instanceof DateTimeImmutable) {
            $query->andWhere('p.takenAt >= :from')->setParameter('from', $takenFrom, 'datetime_utc_immutable');
        }

        if ($takenUntil instanceof DateTimeImmutable) {
            $query->andWhere('p.takenAt <= :until')->setParameter('until', $takenUntil, 'datetime_utc_immutable');
        }

        return $query;
    }

    /**
     * @param list<Visibility> $visibilities
     *
     * @return list<string>
     */
    private function values(array $visibilities): array
    {
        return array_map(static fn (Visibility $visibility): string => $visibility->value, $visibilities);
    }
}
