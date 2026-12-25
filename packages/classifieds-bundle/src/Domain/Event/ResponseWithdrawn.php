<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;

/**
 * The member took their answer back: the application tells the author.
 */
final readonly class ResponseWithdrawn
{
    public function __construct(
        public ListingId $ad,
        public ResponseId $response,
        public MemberId $author,
    ) {
    }
}
