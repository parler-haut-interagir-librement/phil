<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Contract\PartnerListings;
use Phil\MatchmakingBundle\Domain\Contract\ResponseRecords;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Domain\ResponseRecord;

/**
 * The searches for partners and the records of their responses in memory, for tests and demonstrations; nothing
 * outlives the process.
 */
final class InMemoryPartnerListings implements PartnerListings, ResponseRecords
{
    /** @var array<string, Listing> */
    private array $listings = [];

    /** @var array<string, AcceptanceMode> */
    private array $acceptances = [];

    /** @var array<string, ResponseRecord> */
    private array $records = [];

    #[Override]
    public function add(Listing $listing): bool
    {
        if (isset($this->listings[$listing->id->value])) {
            return false;
        }

        $this->listings[$listing->id->value] = $listing;

        return true;
    }

    #[Override]
    public function save(Listing $listing): void
    {
        $this->listings[$listing->id->value] = $listing;
    }

    #[Override]
    public function get(ListingId $id): ?Listing
    {
        return $this->listings[$id->value] ?? null;
    }

    #[Override]
    public function visible(ListingKind $kind, PlacePreference $place, DateTimeImmutable $at): iterable
    {
        $visible = array_filter(
            $this->listings,
            static fn (Listing $listing): bool => $listing->kind->equals($kind) && $listing->isVisibleAt($at) && $place->admits($listing->location),
        );
        usort($visible, static fn (Listing $one, Listing $other): int => $other->publishedAt <=> $one->publishedAt);

        return $visible;
    }

    #[Override]
    public function expiringBy(ListingKind $kind, DateTimeImmutable $by, int $limit): iterable
    {
        $expiring = array_filter(
            $this->listings,
            static fn (Listing $listing): bool => $listing->kind->equals($kind) && ListingStatus::Published === $listing->status && $listing->expiresAt <= $by,
        );
        usort($expiring, static fn (Listing $one, Listing $other): int => $one->expiresAt <=> $other->expiresAt);

        return \array_slice($expiring, 0, $limit);
    }

    #[Override]
    public function saveAcceptance(ListingId $listing, AcceptanceMode $mode): void
    {
        $this->acceptances[$listing->value] = $mode;
    }

    #[Override]
    public function acceptanceOf(ListingId $listing): ?AcceptanceMode
    {
        return $this->acceptances[$listing->value] ?? null;
    }

    #[Override]
    public function saveRecord(ResponseRecord $record): void
    {
        $this->records[$record->response->value] = $record;
    }

    #[Override]
    public function record(ResponseId $response): ?ResponseRecord
    {
        return $this->records[$response->value] ?? null;
    }

    #[Override]
    public function overdue(DateTimeImmutable $at, int $limit): iterable
    {
        $overdue = array_filter($this->records, static fn (ResponseRecord $record): bool => $record->isOverdueAt($at));
        usort($overdue, static fn (ResponseRecord $one, ResponseRecord $other): int => $one->answerBy <=> $other->answerBy);

        return \array_slice($overdue, 0, $limit);
    }

    #[Override]
    public function decisionsFor(MemberId $author, int $limit): iterable
    {
        $decided = array_filter(
            $this->records,
            static fn (ResponseRecord $record): bool => $record->author->equals($author)
                && $record->answerBy instanceof DateTimeImmutable
                && \in_array($record->status, [ResponseStatus::Accepted, ResponseStatus::Declined], true),
        );
        usort($decided, static fn (ResponseRecord $one, ResponseRecord $other): int => $other->decidedAt <=> $one->decidedAt);

        return \array_slice($decided, 0, $limit);
    }

    public function reset(): void
    {
        $this->listings = [];
        $this->acceptances = [];
        $this->records = [];
    }
}
