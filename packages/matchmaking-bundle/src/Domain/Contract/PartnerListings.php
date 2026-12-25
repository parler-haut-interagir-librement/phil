<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\PlacePreference;

/**
 * Where the searches for partners live, with the acceptance mode each author chose; the records of their responses
 * live in {@see ResponseRecords}. The bundle checks again whatever a store narrows a read to, so a store may return
 * more than asked, never less.
 */
interface PartnerListings
{
    /**
     * Writes a new listing, unless one already has its identifier: then it changes nothing and answers false. The check
     * and the write are one step, so that of two requests at the same instant only one is answered true.
     */
    public function add(Listing $listing): bool;

    public function save(Listing $listing): void;

    public function get(ListingId $id): ?Listing;

    /**
     * The listings of the kind visible at the instant whose location the place admits, newest publication first.
     *
     * @return iterable<Listing>
     */
    public function visible(ListingKind $kind, PlacePreference $place, DateTimeImmutable $at): iterable;

    /**
     * Published listings of the kind whose expiry comes at or before the instant, soonest first, at most `$limit`.
     *
     * @return iterable<Listing>
     */
    public function expiringBy(ListingKind $kind, DateTimeImmutable $by, int $limit): iterable;

    public function saveAcceptance(ListingId $listing, AcceptanceMode $mode): void;

    /**
     * The mode the author chose for the listing, or null when they chose none.
     */
    public function acceptanceOf(ListingId $listing): ?AcceptanceMode;
}
