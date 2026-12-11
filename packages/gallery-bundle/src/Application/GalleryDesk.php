<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\Contract\GalleryPolicy;
use Phil\GalleryBundle\Application\Exception\AccessDenied;
use Phil\GalleryBundle\Application\Exception\AlbumNotFound;
use Phil\GalleryBundle\Application\Exception\PhotoNotFound;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\Repository\GalleryRepository;
use Phil\GalleryBundle\Domain\Values;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * What the services of the gallery share: the albums and photos found for whoever acts on them, the media checked,
 * the clock, and the most photos an album holds.
 *
 * An album the member does not see is not found, so that its existence is told to no one; one they see but do not
 * edit is refused.
 */
final readonly class GalleryDesk
{
    public const int MAX_PHOTOS = 10_000;

    /**
     * @param int<1, max> $maxPhotos
     */
    public function __construct(
        public GalleryRepository $repository,
        public GalleryPolicy $policy,
        private MediaRepository $media,
        private ClockInterface $clock,
        public int $maxPhotos = 2_000,
    ) {
        if ($maxPhotos > self::MAX_PHOTOS) {
            throw InvalidGallery::because(\sprintf('An album holds at most %d photos.', self::MAX_PHOTOS));
        }
    }

    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    public function newId(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    public function visibleAlbum(string $albumId, ?string $viewer): Album
    {
        $album = $this->repository->album($albumId);

        if (!$album instanceof Album || !$this->policy->canView($album, $viewer)) {
            throw AlbumNotFound::withId($albumId);
        }

        return $album;
    }

    public function editableAlbum(string $albumId, string $editor): Album
    {
        $album = $this->visibleAlbum($albumId, $editor);

        if (!$this->policy->canEdit($album, $editor)) {
            throw AccessDenied::because('Only the editors of an album change it.');
        }

        return $album;
    }

    /**
     * @return array{Photo, Album}
     */
    public function editablePhoto(string $photoId, string $editor): array
    {
        $photo = $this->repository->photo($photoId) ?? throw PhotoNotFound::withId($photoId);

        try {
            return [$photo, $this->editableAlbum($photo->albumId(), $editor)];
        } catch (AlbumNotFound) {
            throw PhotoNotFound::withId($photoId);
        }
    }

    /**
     * A new photo at the end of a plain album that has room for it, of an image medium.
     *
     * @throws InvalidGallery when the album is smart or full, or the medium is not an image
     */
    public function newPhoto(Album $album, string $mediaId, ?string $contributor): Photo
    {
        if ($album->isSmart()) {
            throw InvalidGallery::because('A smart album holds no photo of its own: its rule gathers them.');
        }

        if ($this->repository->countPhotos($album->id(), null) >= $this->maxPhotos) {
            throw InvalidGallery::because(\sprintf('An album holds at most %d photos.', $this->maxPhotos));
        }

        $media = $this->image($mediaId);

        return new Photo($this->newId(), $album->id(), MediaId::fromString($media->id), $this->repository->nextPosition($album->id()), $contributor, $this->now());
    }

    /**
     * The medium of a photo: an image phil/media-bundle keeps.
     */
    private function image(string $mediaId): Media
    {
        $media = $this->media->get(Values::id($mediaId, 'medium'));

        if (!$media instanceof Media || !$media->file()->isImage()) {
            throw InvalidGallery::because(\sprintf('The medium "%s" is not an image of the media library.', $mediaId));
        }

        return $media;
    }

    public function altOf(Photo $photo): ?string
    {
        return $this->media->get($photo->media()->value)?->alt();
    }

    /**
     * The media of these photos, by identifier, in one read.
     *
     * @param list<Photo> $photos
     *
     * @return array<string, Media>
     */
    public function mediaOf(array $photos): array
    {
        return $this->media->getMany(...array_map(static fn (Photo $photo): string => $photo->media()->value, $photos));
    }
}
