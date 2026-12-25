<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use Phil\Listings\ListingId;
use Phil\Listings\MemberId;

/**
 * The ad is shown to everyone: for the first time, approved by a moderator, relaunched by its author,
 * or extended by them once expired.
 */
final readonly class AdPublished
{
    public function __construct(
        public ListingId $ad,
        public MemberId $author,
    ) {
    }
}
