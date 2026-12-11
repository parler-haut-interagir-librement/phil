<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\PhotoStatus;
use Phil\GalleryBundle\Domain\Values;
use Phil\MediaBundle\Domain\ValueObject\MediaId;

/**
 * A photo of an album: a medium of phil/media-bundle at a place in the album, its caption, its alternative text when
 * it says more than the medium's own, the instant it was taken, and the member who contributed it. The medium is kept
 * in a column of type `phil_media`, so that phil/media-bundle refuses to delete a medium an album still shows.
 *
 * Nothing is published without an alternative text, the photo's or the medium's.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_gallery_photo_album', columns: ['album_id', 'status', 'position'])]
#[ORM\Index(name: 'phil_gallery_photo_taken', columns: ['status', 'taken_at'])]
#[ORM\Index(name: 'phil_gallery_photo_contributor', columns: ['contributor'])]
#[ORM\Index(name: 'phil_gallery_photo_media', columns: ['media'])]
final class Photo
{
    public const string TABLE = 'phil_gallery_photo';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'album_id', length: 36, options: ['fixed' => true])]
    private string $albumId;

    #[ORM\Column(name: 'position', type: 'integer')]
    private int $position;

    #[ORM\Column(name: 'caption', length: Values::MAX_CAPTION_LENGTH, nullable: true)]
    private ?string $caption = null;

    #[ORM\Column(name: 'alt', length: Values::MAX_ALT_LENGTH, nullable: true)]
    private ?string $alt = null;

    #[ORM\Column(name: 'taken_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $takenAt = null;

    #[ORM\Column(name: 'contributor', length: Values::MAX_MEMBER_LENGTH, nullable: true)]
    private ?string $contributor;

    #[ORM\Column(name: 'status', length: 16, enumType: PhotoStatus::class)]
    private PhotoStatus $status = PhotoStatus::Pending;

    public function __construct(
        string $id,
        string $albumId,
        #[ORM\Column(name: 'media', type: 'phil_media')]
        private MediaId $media,
        int $position,
        ?string $contributor,
        #[ORM\Column(name: 'added_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $addedAt,
    ) {
        $this->id = Values::id($id, 'photo');
        $this->albumId = Values::id($albumId, 'album');
        $this->position = $this->place($position);
        $this->contributor = null === $contributor ? null : Values::member($contributor);
    }

    /**
     * Gives the photo its caption and alternative text; blank is none.
     *
     * @throws InvalidGallery when a published photo would be left without an alternative text
     */
    public function describe(?string $caption, ?string $alt, ?string $mediaAlt): void
    {
        $alt = Values::alt($alt);

        if (PhotoStatus::Pending !== $this->status && null === $alt && null === Values::alt($mediaAlt)) {
            throw InvalidGallery::because("A shown photo keeps an alternative text, its own or its medium's.");
        }

        $this->caption = Values::caption($caption);
        $this->alt = $alt;
    }

    public function date(?DateTimeImmutable $takenAt): void
    {
        $this->takenAt = $takenAt?->setTimezone(new DateTimeZone('UTC'));
    }

    public function moveTo(int $position): void
    {
        $this->position = $this->place($position);
    }

    /**
     * Shows the photo to whoever sees its album: a contribution approved, or a hidden photo shown again.
     *
     * @throws InvalidGallery when neither the photo nor its medium has an alternative text
     */
    public function publish(?string $mediaAlt): void
    {
        if (null === $this->altFor($mediaAlt)) {
            throw InvalidGallery::because("A photo is shown with an alternative text, its own or its medium's: describe it first.");
        }

        $this->status = PhotoStatus::Published;
    }

    public function hide(): void
    {
        $this->status = PhotoStatus::Hidden;
    }

    /**
     * Forgets the member who contributed the photo, who erased their account.
     */
    public function forgetContributor(): void
    {
        $this->contributor = null;
    }

    /**
     * The text read in place of the photo: its own, else its medium's.
     */
    public function altFor(?string $mediaAlt): ?string
    {
        return $this->alt ?? Values::alt($mediaAlt);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function albumId(): string
    {
        return $this->albumId;
    }

    public function media(): MediaId
    {
        return $this->media;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function caption(): ?string
    {
        return $this->caption;
    }

    public function alt(): ?string
    {
        return $this->alt;
    }

    public function takenAt(): ?DateTimeImmutable
    {
        return $this->takenAt;
    }

    public function contributor(): ?string
    {
        return $this->contributor;
    }

    public function status(): PhotoStatus
    {
        return $this->status;
    }

    public function isPublished(): bool
    {
        return PhotoStatus::Published === $this->status;
    }

    public function addedAt(): DateTimeImmutable
    {
        return $this->addedAt;
    }

    private function place(int $position): int
    {
        return $position >= 0 ? $position : throw InvalidGallery::because("A photo's place in its album is 0 or more.");
    }
}
