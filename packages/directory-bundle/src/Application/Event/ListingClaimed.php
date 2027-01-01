<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Event;

use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;

/**
 * A person claimed a listing: dispatched once it is written, for the application to tell the administrators.
 */
final readonly class ListingClaimed
{
    public function __construct(
        public ClaimId $claim,
        public ListingId $listing,
    ) {
    }
}
