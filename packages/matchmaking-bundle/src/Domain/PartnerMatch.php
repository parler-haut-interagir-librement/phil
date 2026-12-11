<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use DateTimeImmutable;
use Phil\Listings\Criteria;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Title;

/**
 * One listing a search found, as the searcher may see it: its area without the exact place, and no author, whom
 * only an accepted response introduces.
 */
final readonly class PartnerMatch
{
    private function __construct(
        public ListingId $listing,
        public Title $title,
        public Criteria $criteria,
        public Location $location,
        public ?int $minimumAge,
        public ?DateTimeImmutable $expiresAt,
    ) {
    }

    public static function of(Listing $listing, MemberId $searcher): self
    {
        return new self($listing->id, $listing->title, $listing->criteria, $listing->locationFor($searcher, false), $listing->minimumAge, $listing->expiresAt);
    }
}
