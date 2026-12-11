<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Visibility;

/**
 * Where albums and their photos are kept; each write is done when the method returns.
 */
interface GalleryRepository
{
    public function album(string $id): ?Album;

    public function photo(string $id): ?Photo;

    public function save(Album|Photo ...$objects): void;

    /**
     * Removes photos, and albums with every photo they hold.
     */
    public function remove(Album|Photo ...$objects): void;

    /**
     * The albums of an event, the oldest first.
     *
     * @return list<Album>
     */
    public function albumsOfEvent(string $eventId): array;

    /**
     * The albums of these visibilities, the newest first.
     *
     * @param list<Visibility> $visibilities
     *
     * @return list<Album>
     */
    public function albums(array $visibilities, int $limit, int $offset): array;

    /**
     * Every album of an owner, the newest first.
     *
     * @return list<Album>
     */
    public function ownedBy(string $owner): array;

    /**
     * The photos of an album in their order, of one status when one is given.
     *
     * @return list<Photo>
     */
    public function photos(string $albumId, ?PhotoStatus $status, int $limit, int $offset): array;

    public function countPhotos(string $albumId, ?PhotoStatus $status): int;

    /**
     * The place after the last photo of an album: 0 for an empty album.
     */
    public function nextPosition(string $albumId): int;

    /**
     * What a smart album shows: the published photos of the plain albums of these visibilities, among these photos
     * when a list is given, taken within the period when one is given; in the order they were taken, those without a
     * date last.
     *
     * @param list<string>|null $photoIds
     * @param list<Visibility>  $visibilities
     *
     * @return list<Photo>
     */
    public function gathered(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities, int $limit, int $offset): array;

    /**
     * @param list<string>|null $photoIds
     * @param list<Visibility>  $visibilities
     */
    public function countGathered(?array $photoIds, ?DateTimeImmutable $takenFrom, ?DateTimeImmutable $takenUntil, array $visibilities): int;

    /**
     * Every photo a member contributed.
     *
     * @return list<Photo>
     */
    public function contributedBy(string $member): array;
}
