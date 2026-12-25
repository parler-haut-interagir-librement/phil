<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Model;

use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ClassifiedsBundle\Domain\AdDetails;
use Phil\ClassifiedsBundle\Domain\Description;
use Phil\ClassifiedsBundle\Domain\EventHandover;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\ClassifiedsBundle\Domain\PlainText;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\ClassifiedsBundle\Domain\PriceKind;
use Phil\Listings\KindPolicy;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\ModerationReason;
use Phil\Listings\Title;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * An ad: its phil/listings listing, which carries its title, place, status and dates, and what it adds to it — the
 * category and its fields, the price, the photos, the event or the public places where it changes hands, and how it
 * ended.
 *
 * The transitions are those of {@see Listing}: a service takes {@see self::listing()}, asks it for the next one, and
 * gives it back to {@see self::follow()}.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_classifieds_ad_visible', columns: ['kind', 'status', 'published_at'])]
#[ORM\Index(name: 'phil_classifieds_ad_category', columns: ['kind', 'status', 'category', 'published_at'])]
#[ORM\Index(name: 'phil_classifieds_ad_expiry', columns: ['kind', 'status', 'expires_at'])]
#[ORM\Index(name: 'phil_classifieds_ad_changed', columns: ['kind', 'status', 'changed_at'])]
#[ORM\Index(name: 'phil_classifieds_ad_author', columns: ['author', 'created_at'])]
#[ORM\Index(name: 'phil_classifieds_ad_event', columns: ['event_id'])]
final class Ad
{
    public const string TABLE = 'phil_classifieds_ad';

    /** The statuses of an ad no one works on or reads any more. */
    public const array DORMANT = [ListingStatus::Draft, ListingStatus::Rejected, ListingStatus::Expired, ListingStatus::Closed, ListingStatus::Removed];

    /** Folding the case may turn one character into three. */
    public const int AREA_KEY_LENGTH = 3 * Location::MAX_AREA_LENGTH;

    #[ORM\Column(name: 'title', length: Title::MAX_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'area', length: Location::MAX_AREA_LENGTH, nullable: true)]
    private ?string $area;

    #[ORM\Column(name: 'area_key', length: self::AREA_KEY_LENGTH, nullable: true)]
    private ?string $areaKey;

    #[ORM\Column(name: 'exact', length: Location::MAX_EXACT_LENGTH, nullable: true)]
    private ?string $exact;

    #[ORM\Column(name: 'minimum_age', type: 'integer', nullable: true)]
    private ?int $minimumAge;

    #[ORM\Column(name: 'status', length: 16, enumType: ListingStatus::class)]
    private ListingStatus $status;

    #[ORM\Column(name: 'published_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $publishedAt;

    #[ORM\Column(name: 'expires_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'extensions', type: 'integer')]
    private int $extensions;

    #[ORM\Column(name: 'reminded_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $remindedAt;

    /** The members who reported it, each between two spaces, so that the reports of one of them are found by a `LIKE`. */
    #[ORM\Column(name: 'reporters', type: 'text')]
    private string $reporters;

    #[ORM\Column(name: 'moderation_reason', length: ModerationReason::MAX_LENGTH, nullable: true)]
    private ?string $moderationReason;

    #[ORM\Column(name: 'category', length: 40)]
    private string $category;

    #[ORM\Column(name: 'description', type: 'text')]
    private string $description;

    #[ORM\Column(name: 'price_kind', length: 16, enumType: PriceKind::class)]
    private PriceKind $priceKind;

    #[ORM\Column(name: 'price_amount', type: 'bigint', nullable: true)]
    private ?int $priceAmount;

    #[ORM\Column(name: 'price_currency', length: 3, nullable: true)]
    private ?string $priceCurrency;

    /** @var array<string, list<string>|int|bool> */
    #[ORM\Column(name: 'fields', type: 'json')]
    private array $fields;

    #[ORM\Column(name: 'event_id', length: 64, nullable: true)]
    private ?string $eventId;

    /** @var array{id: string, name: string, zone: string, hours: non-empty-list<array{string, string}>}|null */
    #[ORM\Column(name: 'event', type: 'json', nullable: true)]
    private ?array $event;

    /** @var list<string> the keys of the public places the author proposes */
    #[ORM\Column(name: 'meeting_places', type: 'json')]
    private array $meetingPlaces;

    /** @var list<array{id: string, alt: string}> */
    #[ORM\Column(name: 'photos', type: 'json')]
    private array $photos = [];

    /** Counts what readers see changed, so that a moderator approves what they read. */
    #[ORM\Column(name: 'revision', type: 'integer')]
    private int $revision = 1;

    #[ORM\Column(name: 'outcome', length: 16, nullable: true, enumType: Outcome::class)]
    private ?Outcome $outcome = null;

    #[ORM\Column(name: 'shown_until', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $shownUntil = null;

    #[ORM\Column(name: 'changed_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $changedAt;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: ListingId::MAX_LENGTH)]
        public readonly string $id,
        #[ORM\Column(name: 'kind', length: ListingKind::MAX_LENGTH)]
        public readonly string $kind,
        #[ORM\Column(name: 'author', length: MemberId::MAX_LENGTH)]
        public readonly string $author,
        // Not readonly: reading the row again under a lock gives another object for the same instant, which the ORM refuses.
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        public private(set) DateTimeImmutable $createdAt,
        Listing $listing,
        AdDetails $details,
    ) {
        $this->describe($details);
        $this->follow($listing, $createdAt);
    }

    /**
     * A new ad, seen by its author only.
     */
    public static function draft(ListingId $id, KindPolicy $policy, MemberId $author, Title $title, AdDetails $details, Location $location, ?int $minimumAge, DateTimeImmutable $at): self
    {
        $listing = Listing::draft($id, $policy, $author, $title, $details->criteria(), $location, $minimumAge, $at);

        return new self($id->value, $policy->kind->value, $author->value, $at, $listing, $details);
    }

    public function listing(): Listing
    {
        return Listing::restore(
            ListingId::of($this->id),
            ListingKind::of($this->kind),
            MemberId::of($this->author),
            Title::of($this->title),
            $this->details()->criteria(),
            null === $this->area ? Location::online() : Location::area($this->area, $this->exact),
            $this->minimumAge,
            $this->status,
            $this->createdAt,
            $this->publishedAt,
            $this->expiresAt,
            $this->extensions,
            $this->remindedAt,
            array_map(MemberId::of(...), $this->reporterIds()),
            null === $this->moderationReason ? null : ModerationReason::of($this->moderationReason),
        );
    }

    public function details(): AdDetails
    {
        return AdDetails::of(
            $this->category,
            Description::of($this->description),
            $this->price(),
            $this->fields,
            null === $this->event ? null : EventHandover::fromArray($this->event),
            $this->meetingPlaces,
        );
    }

    /**
     * Takes the listing after one of its transitions.
     */
    public function follow(Listing $listing, DateTimeImmutable $at): void
    {
        $this->title = $listing->title->value;
        $this->area = $listing->location->area;
        $this->areaKey = null === $this->area ? null : PlainText::key($this->area);
        $this->exact = $listing->location->exact;
        $this->minimumAge = $listing->minimumAge;
        $this->status = $listing->status;
        $this->publishedAt = $listing->publishedAt;
        $this->expiresAt = $listing->expiresAt;
        $this->extensions = $listing->extensions;
        $this->remindedAt = $listing->remindedAt;
        $this->reporters = [] === $listing->reporters ? '' : ' '.implode(' ', array_map(static fn (MemberId $reporter): string => $reporter->value, $listing->reporters)).' ';
        $this->moderationReason = $listing->moderationReason?->value;
        $this->changedAt = $at;
    }

    /**
     * Takes the listing and the details its author, or the team, rewrote.
     */
    public function rewrite(Listing $listing, AdDetails $details, DateTimeImmutable $at): void
    {
        $this->describe($details);
        $this->follow($listing, $at);
        ++$this->revision;
    }

    /**
     * Takes the listing its author closed. An ad that was visible keeps its page until `$shownUntil`, marked with its
     * outcome, unless it was withdrawn; one that no one could see stays unseen.
     */
    public function close(Listing $listing, Outcome $outcome, int $shownDays, DateTimeImmutable $at): void
    {
        $visible = $this->isVisibleAt($at);
        $this->follow($listing, $at);
        $this->outcome = $outcome;
        $this->shownUntil = $visible && Outcome::Withdrawn !== $outcome
            ? $at->add(new DateInterval(\sprintf('P%dD', $shownDays)))
            : null;
    }

    /**
     * @throws InvalidAd when the ad has `$most` photos already
     */
    public function addPhoto(Photo $photo, int $most): void
    {
        if (\count($this->photos) >= $most) {
            throw InvalidAd::because(AdProblem::TooManyPhotos, \sprintf('An ad has at most %d photos.', $most));
        }

        $this->show([...$this->photos(), $photo]);
    }

    /**
     * @throws InvalidAd when the ad has no such photo
     */
    public function removePhoto(string $id): void
    {
        $this->photo($id);
        $this->show(array_values(array_filter($this->photos(), static fn (Photo $photo): bool => $photo->id !== $id)));
    }

    /**
     * @throws InvalidAd when the ad has no such photo, or the text is out of bounds
     */
    public function describePhoto(string $id, string $alt): void
    {
        $described = $this->photo($id)->describedAs($alt);
        $this->show(array_map(static fn (Photo $photo): Photo => $photo->id === $id ? $described : $photo, $this->photos()));
    }

    /**
     * The first photo is the one lists show.
     *
     * @param list<string> $ids each photo of the ad, once
     *
     * @throws InvalidAd
     */
    public function orderPhotos(array $ids): void
    {
        if (\count($ids) !== \count($this->photos) || \count(array_unique($ids)) !== \count($ids)) {
            throw InvalidAd::because(AdProblem::UnknownPhoto, 'The order of the photos names each of them once.');
        }

        $this->show(array_map($this->photo(...), $ids));
    }

    /**
     * @return list<Photo>
     */
    public function photos(): array
    {
        return array_map(static fn (array $photo): Photo => Photo::of($photo['id'], $photo['alt']), $this->photos);
    }

    public function title(): string
    {
        return $this->title;
    }

    public function status(): ListingStatus
    {
        return $this->status;
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function outcome(): ?Outcome
    {
        return $this->outcome;
    }

    public function isVisibleAt(DateTimeImmutable $at): bool
    {
        return ListingStatus::Published === $this->status && $this->expiresAt instanceof DateTimeImmutable && $at < $this->expiresAt;
    }

    /**
     * Whether its page is public: the ad is visible, or was closed a short while ago.
     */
    public function isShownAt(DateTimeImmutable $at): bool
    {
        return $this->isVisibleAt($at)
            || (ListingStatus::Closed === $this->status && $this->shownUntil instanceof DateTimeImmutable && $at < $this->shownUntil);
    }

    /**
     * Whether no one works on it or reads it any more, nor changed it since the instant: the purge deletes it.
     */
    public function isDormantSince(DateTimeImmutable $before): bool
    {
        return \in_array($this->status, self::DORMANT, true) && $this->changedAt < $before;
    }

    public function isReportedBy(string $member): bool
    {
        return \in_array($member, $this->reporterIds(), true);
    }

    /**
     * Forgets that the member reported the ad, for an erasure request; an ad hidden by reports stays so until a
     * moderator decides.
     */
    public function forgetReporter(string $member): bool
    {
        $reporters = $this->reporterIds();
        $kept = array_filter($reporters, static fn (string $reporter): bool => $reporter !== $member);

        if (\count($kept) === \count($reporters)) {
            return false;
        }

        $this->reporters = [] === $kept ? '' : ' '.implode(' ', $kept).' ';

        return true;
    }

    private function describe(AdDetails $details): void
    {
        $this->category = $details->category;
        $this->description = $details->description->value;
        $this->priceKind = $details->price->kind;
        $this->priceAmount = $details->price->amount?->minorUnits;
        $this->priceCurrency = $details->price->amount?->currency->code;
        $this->fields = $details->fields;
        $this->eventId = $details->handover?->eventId;
        $this->event = $details->handover?->toArray();
        $this->meetingPlaces = $details->places;
    }

    private function price(): Price
    {
        return match ($this->priceKind) {
            PriceKind::Amount => Price::amount(Money::of((int) $this->priceAmount, Currency::of((string) $this->priceCurrency))),
            PriceKind::Free => Price::free(),
            PriceKind::Swap => Price::swap(),
            PriceKind::Unstated => Price::unstated(),
        };
    }

    /**
     * @param list<Photo> $photos
     */
    private function show(array $photos): void
    {
        $this->photos = array_map(static fn (Photo $photo): array => ['id' => $photo->id, 'alt' => $photo->alt], $photos);
        ++$this->revision;
    }

    private function photo(string $id): Photo
    {
        return array_find($this->photos(), static fn (Photo $photo): bool => $photo->id === $id)
            ?? throw InvalidAd::because(AdProblem::UnknownPhoto, 'The ad has no such photo.');
    }

    /**
     * @return list<string>
     */
    private function reporterIds(): array
    {
        return '' === $this->reporters ? [] : explode(' ', trim($this->reporters));
    }
}
