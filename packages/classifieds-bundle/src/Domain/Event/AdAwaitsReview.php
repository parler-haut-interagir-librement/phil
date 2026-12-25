<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use Phil\Listings\ListingId;
use Phil\Listings\MemberId;

/**
 * The ad waits for a moderator: submitted or edited in a kind moderated before publication, or hidden by reports.
 */
final readonly class AdAwaitsReview
{
    public function __construct(
        public ListingId $ad,
        public MemberId $author,
        public bool $reported,
    ) {
    }
}
