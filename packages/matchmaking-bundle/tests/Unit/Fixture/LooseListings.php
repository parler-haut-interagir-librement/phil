<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Contract\PartnerListings;
use Phil\MatchmakingBundle\Domain\Contract\ResponseRecords;
use Phil\MatchmakingBundle\Domain\PlacePreference;
use Phil\MatchmakingBundle\Domain\ResponseRecord;

/**
 * A store that narrows nothing: every read returns all it keeps, in the order saved, so that a test sees the bundle
 * check again what a store returns.
 */
final class LooseListings implements PartnerListings, ResponseRecords
{
    /** @var array<string, Listing> */
    public array $listings = [];

    /** @var array<string, ResponseRecord> */
    public array $records = [];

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
        return array_values($this->listings);
    }

    #[Override]
    public function expiringBy(ListingKind $kind, DateTimeImmutable $by, int $limit): iterable
    {
        return [];
    }

    #[Override]
    public function saveAcceptance(ListingId $listing, AcceptanceMode $mode): void
    {
    }

    #[Override]
    public function acceptanceOf(ListingId $listing): ?AcceptanceMode
    {
        return null;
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
        return array_values($this->records);
    }

    #[Override]
    public function decisionsFor(MemberId $author, int $limit): iterable
    {
        return array_values($this->records);
    }
}
