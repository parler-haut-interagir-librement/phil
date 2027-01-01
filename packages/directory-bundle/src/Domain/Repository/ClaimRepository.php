<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;

/**
 * The claims on the listings.
 */
interface ClaimRepository
{
    public function find(ClaimId $id): ?ListingClaim;

    /**
     * The latest claim of a person on a listing, whatever became of it.
     */
    public function of(ListingId $listing, string $claimant): ?ListingClaim;

    /**
     * The claims that wait on the listings of a genre, the oldest first.
     *
     * @return list<ListingClaim>
     */
    public function waiting(string $genre, int $limit): array;

    /**
     * The claims on the listings of a genre answered after a moment, the latest answer first.
     *
     * @return list<ListingClaim>
     */
    public function answered(string $genre, DateTimeImmutable $after, int $limit): array;

    /**
     * Deletes the proof and the reason of the claims answered at a moment or before; the answer and its date stay.
     *
     * @return int how many claims changed
     */
    public function forgetAnswered(DateTimeImmutable $until): int;

    /**
     * How many claims of a person wait, on any listing.
     */
    public function countWaiting(string $claimant): int;

    /**
     * Reads the claim again, once its listing is held: another administrator may have decided it meanwhile.
     */
    public function refresh(ListingClaim $claim): void;

    public function add(ListingClaim $claim): void;

    public function remove(ListingClaim $claim): void;
}
