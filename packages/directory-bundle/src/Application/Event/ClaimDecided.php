<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Event;

use Phil\DirectoryBundle\Domain\Enum\ClaimStatus;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;

/**
 * An administrator accepted or refused a claim: dispatched once it is written, for the application to tell the person.
 */
final readonly class ClaimDecided
{
    public function __construct(
        public ClaimId $claim,
        public ListingId $listing,
        public ClaimStatus $status,
    ) {
    }
}
