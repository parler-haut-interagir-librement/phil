<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A search for partners comes near its expiry and may still be extended: the application reminds its author, once.
 */
final readonly class ListingExpiresSoon
{
    public function __construct(
        public string $listing,
        public string $author,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
