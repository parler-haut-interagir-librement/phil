<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;

/**
 * The author closed their ad: sold, given, swapped or withdrawn.
 */
final readonly class AdClosed
{
    public function __construct(
        public ListingId $ad,
        public MemberId $author,
        public Outcome $outcome,
    ) {
    }
}
