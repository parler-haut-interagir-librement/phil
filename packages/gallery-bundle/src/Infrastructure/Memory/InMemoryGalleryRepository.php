<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Domain\Visibility;

/**
 * Albums and photos kept by one process, for tests and demonstrations; ordered as the Doctrine repository orders them.
 */
final class InMemoryGalleryRepository implements GalleryRepository
{
    /** @var array<string, Album> */
    private array $albums = [];

    /** @var array<string, Photo> */
    private array $photos = [];

    #[Override]
    public function album(string $id): ?Album
    {
        return $this->albums[$id] ?? null;
    }

    #[Override]
    public function photo(string $id): ?Photo
    {
        return $this->photos[$id] ?? null;
    }

    #[Override]
    public function save(Album|Photo ...$objects): void
    {
        foreach ($objects as $object) {
            if ($object instanceof Album) {
                $this->albums[$object->id()] = $object;
            } else {
                $this->photos[$object->id()] = $object;
            }
        }
    }

    #[Override]
    public function remove(Album|Photo ...$objects): void
    {
        foreach ($objects as $object) {
            if ($object instanceof Album) {
                unset($this->albums[$object->id()]);
                $this->photos = array_filter($this->photos, static fn (Photo $photo): bool => $photo->albumId() !== $object->id());
            } else {
                unset($this->photos[$object->id()]);
            }
        }
    }

    #[Override]
    public function albumsOfEvent(string $eventId): array
    {
        $albums = array_filter($this->albums, static fn (Album $album): bool => $album->eventId() === $eventId);
        usort($albums, static fn (Album $a, Album $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

        return $albums;
    }

    #[Override]
    public function albums(array $visibilities, int $limit, int $offset): array
    {
        return \array_slice($this->newestFirst(array_filter($this->albums, static fn (Album $album): bool => \in_array($album->visibility(), $visibilities, true))), $offset, $limit);
    }

    #[Override]
    public function ownedBy(string $owner): array
    {
        return $this->newestFirst(array_filter($this->albums, static fn (Album $album): bool => $album->owner() === $owner));
    }

    #[Override]
    public function photos(string $albumId, ?PhotoStatus $status, int $limit, int $offset): array
    {
        $photos = $this->ofAlbum($albumId, $status);
        usort($photos, static fn (Photo $a, Photo $b): int => [$a->position(), $a->id()] <=> [$b->position(), $b->id()]);

        return \array_slice($photos, $offset, $limit);
    }

    #[Override]
    public function countPhotos(string $albumId, ?PhotoStatus $status): int
    {
        return \count($this->ofAlbum($albumId, $status));
    }

    #[Override]
    public function nextPosition(string $albumId): int
    {
        $positions = array_map(static fn (Photo $photo): int => $photo->position(), $this->ofAlbum($albumId, null));

        return [] === $positions ? 0 : max($positions) + 1;
    }

    #[Override]
    public function gathered(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities, int $limit, int $offset): array
    {
        $photos = $this->gathering($photoIds, $takenFrom, $takenUntil, $visibilities);
        usort($photos, static fn (Photo $a, Photo $b): int => [!$a->takenAt() instanceof DateTimeImmutable, $a->takenAt(), $a->id()] <=> [!$b->takenAt() instanceof DateTimeImmutable, $b->takenAt(), $b->id()]);

        return \array_slice($photos, $offset, $limit);
    }

    #[Override]
    public function countGathered(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities): int
    {
        return \count($this->gathering($photoIds, $takenFrom, $takenUntil, $visibilities));
    }

    #[Override]
    public function contributedBy(string $member): array
    {
        $photos = array_filter($this->photos, static fn (Photo $photo): bool => $photo->contributor() === $member);
        usort($photos, static fn (Photo $a, Photo $b): int => [$a->addedAt(), $a->id()] <=> [$b->addedAt(), $b->id()]);

        return $photos;
    }

    /**
     * @return array<string, Photo>
     */
    private function ofAlbum(string $albumId, ?PhotoStatus $status): array
    {
        return array_filter($this->photos, static fn (Photo $photo): bool => $photo->albumId() === $albumId && (!$status instanceof PhotoStatus || $photo->status() === $status));
    }

    /**
     * @param list<string>|null $photoIds
     * @param list<Visibility>  $visibilities
     *
     * @return array<string, Photo>
     */
    private function gathering(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities): array
    {
        return array_filter($this->photos, function (Photo $photo) use ($photoIds, $takenFrom, $takenUntil, $visibilities): bool {
            $album = $this->albums[$photo->albumId()] ?? null;
            $takenAt = $photo->takenAt();

            return null !== $album
                && !$album->isSmart()
                && \in_array($album->visibility(), $visibilities, true)
                && $photo->isPublished()
                && (null === $photoIds || \in_array($photo->id(), $photoIds, true))
                && (!$takenFrom instanceof DateTimeImmutable || ($takenAt instanceof DateTimeImmutable && $takenAt >= $takenFrom))
                && (!$takenUntil instanceof DateTimeImmutable || ($takenAt instanceof DateTimeImmutable && $takenAt <= $takenUntil));
        });
    }

    /**
     * @param array<string, Album> $albums
     *
     * @return list<Album>
     */
    private function newestFirst(array $albums): array
    {
        usort($albums, static fn (Album $a, Album $b): int => [$b->createdAt(), $b->id()] <=> [$a->createdAt(), $a->id()]);

        return $albums;
    }
}
