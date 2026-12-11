<?php

declare(strict_types=1);

namespace Phil\WaitlistBundle\Domain\Event;

/**
 * An offer held longer: its entry keeps its places until the new deadline. It carries identifiers only: a listener reads the rest.
 */
final readonly class OfferExtended
{
    public function __construct(
        public string $entryId,
        public string $waitlistId,
    ) {
    }
}
