<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ModerationReason;

/**
 * A moderator turned the ad down, or removed it for good: the application tells its author why.
 */
final readonly class AdRejected
{
    public function __construct(
        public ListingId $ad,
        public MemberId $author,
        public ModerationReason $reason,
        public bool $removed,
    ) {
    }
}
