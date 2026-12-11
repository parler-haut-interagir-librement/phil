<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Fixture;

use DateTimeImmutable;
use Override;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Infrastructure\Memory\InMemoryGalleryRepository;

/**
 * The repository in memory, which records every object saved and removed.
 */
final class SavesCounted implements GalleryRepository
{
    /** @var list<Album|Photo> */
    public array $saved = [];

    /** @var list<Album|Photo> */
    public array $removed = [];

    private readonly InMemoryGalleryRepository $inner;

    public function __construct()
    {
        $this->inner = new InMemoryGalleryRepository();
    }

    #[Override]
    public function album(string $id): ?Album
    {
        return $this->inner->album($id);
    }

    #[Override]
    public function photo(string $id): ?Photo
    {
        return $this->inner->photo($id);
    }

    #[Override]
    public function save(Album|Photo ...$objects): void
    {
        array_push($this->saved, ...$objects);
        $this->inner->save(...$objects);
    }

    #[Override]
    public function remove(Album|Photo ...$objects): void
    {
        array_push($this->removed, ...$objects);
        $this->inner->remove(...$objects);
    }

    #[Override]
    public function albumsOfEvent(string $eventId): array
    {
        return $this->inner->albumsOfEvent($eventId);
    }

    #[Override]
    public function albums(array $visibilities, int $limit, int $offset): array
    {
        return $this->inner->albums($visibilities, $limit, $offset);
    }

    #[Override]
    public function ownedBy(string $owner): array
    {
        return $this->inner->ownedBy($owner);
    }

    #[Override]
    public function photos(string $albumId, ?PhotoStatus $status, int $limit, int $offset): array
    {
        return $this->inner->photos($albumId, $status, $limit, $offset);
    }

    #[Override]
    public function countPhotos(string $albumId, ?PhotoStatus $status): int
    {
        return $this->inner->countPhotos($albumId, $status);
    }

    #[Override]
    public function nextPosition(string $albumId): int
    {
        return $this->inner->nextPosition($albumId);
    }

    #[Override]
    public function gathered(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities, int $limit, int $offset): array
    {
        return $this->inner->gathered($photoIds, $takenFrom, $takenUntil, $visibilities, $limit, $offset);
    }

    #[Override]
    public function countGathered(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities): int
    {
        return $this->inner->countGathered($photoIds, $takenFrom, $takenUntil, $visibilities);
    }

    #[Override]
    public function contributedBy(string $member): array
    {
        return $this->inner->contributedBy($member);
    }
}
