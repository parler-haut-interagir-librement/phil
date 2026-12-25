<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Integration\Privacy;

use DateTimeInterface;
use Generator;
use Override;
use Phil\ClassifiedsBundle\Application\AdUpkeep;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Contract\AdResponseRepository;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\ListingKind;
use Phil\Listings\MemberId;
use Phil\Money\Money;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The part of the ads in an access or erasure request. The export holds the member's ads, the responses they
 * sent and the ads they reported. The erasure deletes the first two, with the photos and the responses to those ads, and
 * forgets the reports.
 */
final readonly class AdsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'classifieds';

    private const int BATCH = 100;

    public function __construct(
        private AdRepository $ads,
        private AdResponseRepository $responses,
        private AdUpkeep $upkeep,
        private ListingKind $kind,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $member = $this->member($subject);

        if (!$member instanceof MemberId) {
            return [];
        }

        return array_filter([
            'ads' => array_map($this->ad(...), iterator_to_array($this->adsOf($member), false)),
            'responses' => array_map(static fn (AdResponse $response): array => [
                'ad' => $response->ad->title(),
                'status' => $response->status()->value,
                'sent_at' => $response->sentAt->format(DateTimeInterface::ATOM),
                'decided_at' => $response->decidedAt()?->format(DateTimeInterface::ATOM),
            ], iterator_to_array($this->responsesOf($member), false)),
            'reported_ads' => array_map(static fn (Ad $ad): string => $ad->title(), $this->ads->reportedBy($member)),
        ], static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if ($member instanceof MemberId) {
            while ([] !== $ads = $this->ads->ofAuthor($this->kind, $member, self::BATCH, 0)) {
                $this->upkeep->delete(...$ads);
            }

            $this->responses->removeOfRespondent($member);
            $this->ads->forgetReporter($member);
        }

        return ErasureReport::of(self::MODULE, [Ad::TABLE => ErasureEffect::Deleted, AdResponse::TABLE => ErasureEffect::Deleted]);
    }

    /**
     * An identifier the ads never take names no one here.
     */
    private function member(DataSubject $subject): ?MemberId
    {
        try {
            return MemberId::of($subject->value);
        } catch (InvalidListing) {
            return null;
        }
    }

    /**
     * @return Generator<int, Ad>
     */
    private function adsOf(MemberId $member): Generator
    {
        for ($offset = 0; [] !== $ads = $this->ads->ofAuthor($this->kind, $member, self::BATCH, $offset); $offset += self::BATCH) {
            yield from $ads;
        }
    }

    /**
     * @return Generator<int, AdResponse>
     */
    private function responsesOf(MemberId $member): Generator
    {
        for ($offset = 0; [] !== $responses = $this->responses->ofRespondent($member, self::BATCH, $offset); $offset += self::BATCH) {
            yield from $responses;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function ad(Ad $ad): array
    {
        $listing = $ad->listing();
        $details = $ad->details();

        return [
            'title' => $ad->title(),
            'description' => $details->description->value,
            'category' => $details->category,
            'fields' => $details->fields,
            'price' => $details->price->kind->value,
            'amount' => $details->price->amount instanceof Money ? $details->price->amount->toDecimal().' '.$details->price->amount->currency->code : null,
            'area' => $listing->location->area,
            'exact_place' => $listing->location->exact,
            'event' => $details->handover?->toArray(),
            'meeting_places' => $details->places,
            'photos' => array_map(static fn (Photo $photo): string => $photo->alt, $ad->photos()),
            'minimum_age' => $listing->minimumAge,
            'status' => $ad->status()->value,
            'moderation_reason' => $listing->moderationReason?->value,
            'outcome' => $ad->outcome()?->value,
            'created_at' => $ad->createdAt->format(DateTimeInterface::ATOM),
            'published_at' => $listing->publishedAt?->format(DateTimeInterface::ATOM),
            'expires_at' => $listing->expiresAt?->format(DateTimeInterface::ATOM),
        ];
    }
}
