<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application;

use DateTimeImmutable;
use Phil\GalleryBundle\Application\Contract\PhotoTerms;
use Phil\GalleryBundle\Application\Exception\AccessDenied;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;
use Phil\GalleryBundle\Domain\Values;
use Phil\GalleryBundle\Domain\Visibility;

/**
 * What the editors of an album do: create it, describe it, say who sees it and who adds to it, link it to an event,
 * make it smart, add, order, describe, approve, hide and remove its photos, choose its cover, and share it by link.
 */
final readonly class Galleries
{
    /** The bytes of a share secret: 256 bits, written in 43 characters of URL-safe base 64. */
    private const int SECRET_BYTES = 32;

    public function __construct(
        private GalleryDesk $desk,
        private ?PhotoTerms $terms = null,
    ) {
    }

    public function create(string $editor, string $title, ?string $description = null, Visibility $visibility = Visibility::Private, ?string $eventId = null): Album
    {
        if (!$this->desk->policy->canCreate(Values::member($editor))) {
            throw AccessDenied::because('This member does not create albums.');
        }

        $now = $this->desk->now();
        $album = new Album($this->desk->newId(), $title, $description, $editor, $visibility, $now);
        $album->showEvent($eventId, $now);

        $this->desk->repository->save($album);

        return $album;
    }

    public function revise(string $albumId, string $editor, string $title, ?string $description): Album
    {
        return $this->change($albumId, $editor, static fn (Album $album, DateTimeImmutable $at) => $album->revise($title, $description, $at));
    }

    public function restrict(string $albumId, string $editor, Visibility $visibility): Album
    {
        return $this->change($albumId, $editor, static fn (Album $album, DateTimeImmutable $at) => $album->restrict($visibility, $at));
    }

    public function showEvent(string $albumId, string $editor, ?string $eventId): Album
    {
        return $this->change($albumId, $editor, static fn (Album $album, DateTimeImmutable $at) => $album->showEvent($eventId, $at));
    }

    public function acceptContributions(string $albumId, string $editor, ContributionPolicy $contributions): Album
    {
        return $this->change($albumId, $editor, static fn (Album $album, DateTimeImmutable $at) => $album->acceptContributions($contributions, $at));
    }

    /**
     * Makes an empty album smart, or a smart album plain again without a rule.
     *
     * @throws InvalidGallery when the album holds photos, or the rule names terms no taxonomy reads
     */
    public function gather(string $albumId, string $editor, ?SmartRule $rule): Album
    {
        if (!$this->terms instanceof PhotoTerms && true === $rule?->namesTerms()) {
            throw InvalidGallery::because('A smart album names tags or categories only with a taxonomy: install phil/taxonomy-bundle.');
        }

        $album = $this->desk->editableAlbum($albumId, $editor);

        if ($rule instanceof SmartRule && $this->desk->repository->countPhotos($album->id(), null) > 0) {
            throw InvalidGallery::because('Only an empty album becomes smart: its photos would be hidden behind its rule.');
        }

        $album->gather($rule, $this->desk->now());
        $this->desk->repository->save($album);

        return $album;
    }

    /**
     * Adds an image of the media library at the end of the album, shown at once.
     *
     * @throws InvalidGallery when neither the photo nor its medium has an alternative text
     */
    public function add(string $albumId, string $editor, string $mediaId, ?string $caption = null, ?string $alt = null, ?DateTimeImmutable $takenAt = null): Photo
    {
        $album = $this->desk->editableAlbum($albumId, $editor);
        $photo = $this->desk->newPhoto($album, $mediaId, null);
        $mediaAlt = $this->desk->altOf($photo);
        $photo->describe($caption, $alt, $mediaAlt);
        $photo->date($takenAt);
        $photo->publish($mediaAlt);

        $this->desk->repository->save($photo);

        return $photo;
    }

    public function describe(string $photoId, string $editor, ?string $caption, ?string $alt, ?DateTimeImmutable $takenAt): Photo
    {
        [$photo] = $this->desk->editablePhoto($photoId, $editor);
        $photo->describe($caption, $alt, $this->desk->altOf($photo));
        $photo->date($takenAt);

        $this->desk->repository->save($photo);

        return $photo;
    }

    /**
     * Moves a photo to a place in its album, counted from 0 among every photo of the album; a place past the end is
     * the last.
     */
    public function move(string $photoId, string $editor, int $place): void
    {
        [$photo, $album] = $this->desk->editablePhoto($photoId, $editor);

        if ($place < 0) {
            throw InvalidGallery::because("A photo's place in its album is 0 or more.");
        }

        $others = array_filter(
            $this->desk->repository->photos($album->id(), null, $this->desk->maxPhotos, 0),
            static fn (Photo $other): bool => $other->id() !== $photo->id(),
        );
        array_splice($others, min($place, \count($others)), 0, [$photo]);
        $moved = [];

        foreach ($others as $position => $other) {
            if ($other->position() !== $position) {
                $other->moveTo($position);
                $moved[] = $other;
            }
        }

        $this->desk->repository->save(...$moved);
    }

    /**
     * Shows a contribution waiting for its approval, or a hidden photo again.
     */
    public function approve(string $photoId, string $editor): Photo
    {
        [$photo] = $this->desk->editablePhoto($photoId, $editor);
        $photo->publish($this->desk->altOf($photo));
        $this->desk->repository->save($photo);

        return $photo;
    }

    /**
     * Hides a photo from whoever sees its album, and from the cover.
     */
    public function hide(string $photoId, string $editor): Photo
    {
        [$photo, $album] = $this->desk->editablePhoto($photoId, $editor);
        $photo->hide();
        $this->uncover($album, $photo);
        $this->desk->repository->save($photo, $album);

        return $photo;
    }

    /**
     * Removes a photo, or refuses a contribution; the medium stays in the library.
     */
    public function removePhoto(string $photoId, string $editor): void
    {
        [$photo, $album] = $this->desk->editablePhoto($photoId, $editor);
        $this->uncover($album, $photo);
        $this->desk->repository->save($album);
        $this->desk->repository->remove($photo);
    }

    /**
     * Chooses the cover among the shown photos of the album, or none; a smart album has none.
     */
    public function cover(string $albumId, string $editor, ?string $photoId): Album
    {
        $album = $this->desk->editableAlbum($albumId, $editor);
        $photo = null === $photoId ? null : $this->desk->repository->photo($photoId);

        if (null !== $photoId && (!$photo instanceof Photo || $photo->albumId() !== $album->id() || PhotoStatus::Published !== $photo->status())) {
            throw InvalidGallery::because("An album's cover is one of its shown photos.");
        }

        $album->cover($photoId, $this->desk->now());
        $this->desk->repository->save($album);

        return $album;
    }

    /**
     * Opens the album to whoever holds the secret returned, revoking the previous link; the secret is shown once.
     */
    public function share(string $albumId, string $editor): string
    {
        $album = $this->desk->editableAlbum($albumId, $editor);
        $secret = sodium_bin2base64(random_bytes(self::SECRET_BYTES), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $album->share($secret, $this->desk->now());
        $this->desk->repository->save($album);

        return $secret;
    }

    public function unshare(string $albumId, string $editor): Album
    {
        return $this->change($albumId, $editor, static fn (Album $album, DateTimeImmutable $at) => $album->unshare($at));
    }

    /**
     * Removes the album and its photos; their media stay in the library.
     */
    public function remove(string $albumId, string $editor): void
    {
        $this->desk->repository->remove($this->desk->editableAlbum($albumId, $editor));
    }

    /**
     * @param callable(Album, DateTimeImmutable): void $change
     */
    private function change(string $albumId, string $editor, callable $change): Album
    {
        $album = $this->desk->editableAlbum($albumId, $editor);
        $change($album, $this->desk->now());
        $this->desk->repository->save($album);

        return $album;
    }

    private function uncover(Album $album, Photo $photo): void
    {
        if ($album->coverPhotoId() === $photo->id()) {
            $album->cover(null, $this->desk->now());
        }
    }
}
