<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;
use Phil\GalleryBundle\Domain\Values;
use Phil\GalleryBundle\Domain\Visibility;

/**
 * An album: its title and description, its owner, who sees it, the event of the calendar it shows, who may add to
 * it, and its cover. A smart album holds no photo of its own: its rule gathers them from the other albums. Its share
 * link opens it to whoever holds the secret, whatever its visibility; only the SHA-256 of the secret is kept.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_gallery_album_event', columns: ['event_id'])]
#[ORM\Index(name: 'phil_gallery_album_owner', columns: ['owner'])]
#[ORM\Index(name: 'phil_gallery_album_listing', columns: ['visibility', 'created_at'])]
final class Album
{
    public const string TABLE = 'phil_gallery_album';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'title', length: Values::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'description', type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(name: 'owner', length: Values::MAX_MEMBER_LENGTH)]
    private string $owner;

    #[ORM\Column(name: 'event_id', length: Values::MAX_EVENT_LENGTH, nullable: true)]
    private ?string $eventId = null;

    #[ORM\Column(name: 'contributions', length: 16, enumType: ContributionPolicy::class)]
    private ContributionPolicy $contributions = ContributionPolicy::Closed;

    /** @var array<array-key, mixed>|null */
    #[ORM\Column(name: 'rule', type: 'json', nullable: true)]
    private ?array $rule = null;

    #[ORM\Column(name: 'cover_photo', length: 36, nullable: true, options: ['fixed' => true])]
    private ?string $coverPhotoId = null;

    #[ORM\Column(name: 'share_hash', length: 64, nullable: true, options: ['fixed' => true])]
    private ?string $shareHash = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(
        string $id,
        string $title,
        ?string $description,
        string $owner,
        #[ORM\Column(name: 'visibility', length: 7, enumType: Visibility::class)]
        private Visibility $visibility,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Values::id($id, 'album');
        $this->title = Values::title($title);
        $this->description = Values::description($description);
        $this->owner = Values::member($owner);
        $this->updatedAt = $createdAt;
    }

    public function revise(string $title, ?string $description, DateTimeImmutable $at): void
    {
        $this->title = Values::title($title);
        $this->description = Values::description($description);
        $this->updatedAt = $at;
    }

    public function restrict(Visibility $visibility, DateTimeImmutable $at): void
    {
        $this->visibility = $visibility;
        $this->updatedAt = $at;
    }

    /**
     * Links the album to an event of the calendar, or to none; without an event, the participants may no longer add
     * to it.
     */
    public function showEvent(?string $eventId, DateTimeImmutable $at): void
    {
        $this->eventId = null === $eventId ? null : Values::event($eventId);

        if (null === $this->eventId && ContributionPolicy::Participants === $this->contributions) {
            $this->contributions = ContributionPolicy::Closed;
        }

        $this->updatedAt = $at;
    }

    /**
     * @throws InvalidGallery when a smart album would take contributions, or an album without an event would take
     *                        those of its participants
     */
    public function acceptContributions(ContributionPolicy $contributions, DateTimeImmutable $at): void
    {
        if (ContributionPolicy::Closed !== $contributions && $this->isSmart()) {
            throw InvalidGallery::because('A smart album takes no contributions: its photos come from the other albums.');
        }

        if (ContributionPolicy::Participants === $contributions && null === $this->eventId) {
            throw InvalidGallery::because('Only an album linked to an event takes the contributions of its participants.');
        }

        $this->contributions = $contributions;
        $this->updatedAt = $at;
    }

    /**
     * Makes the album smart with its rule, or a plain album again without one; a smart album takes no contributions.
     */
    public function gather(?SmartRule $rule, DateTimeImmutable $at): void
    {
        $this->rule = $rule?->toArray();

        if ($rule instanceof SmartRule) {
            $this->contributions = ContributionPolicy::Closed;
        }

        $this->updatedAt = $at;
    }

    public function cover(?string $photoId, DateTimeImmutable $at): void
    {
        $this->coverPhotoId = null === $photoId ? null : Values::id($photoId, 'photo');
        $this->updatedAt = $at;
    }

    /**
     * Opens the album to whoever holds the secret, revoking the previous link.
     */
    public function share(string $secret, DateTimeImmutable $at): void
    {
        $this->shareHash = hash('sha256', $secret);
        $this->updatedAt = $at;
    }

    public function unshare(DateTimeImmutable $at): void
    {
        $this->shareHash = null;
        $this->updatedAt = $at;
    }

    public function isSharedWith(string $secret): bool
    {
        return null !== $this->shareHash && hash_equals($this->shareHash, hash('sha256', $secret));
    }

    /**
     * Gives the album another owner: the stand-in of a member who erased their account. The share link they gave is
     * revoked, since they can no longer do it.
     */
    public function handTo(string $owner, DateTimeImmutable $at): void
    {
        $this->owner = Values::member($owner);
        $this->shareHash = null;
        $this->updatedAt = $at;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function owner(): string
    {
        return $this->owner;
    }

    public function visibility(): Visibility
    {
        return $this->visibility;
    }

    public function eventId(): ?string
    {
        return $this->eventId;
    }

    public function contributions(): ContributionPolicy
    {
        return $this->contributions;
    }

    public function rule(): ?SmartRule
    {
        return null === $this->rule ? null : SmartRule::fromArray($this->rule);
    }

    public function isSmart(): bool
    {
        return null !== $this->rule;
    }

    public function coverPhotoId(): ?string
    {
        return $this->coverPhotoId;
    }

    public function isShared(): bool
    {
        return null !== $this->shareHash;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
