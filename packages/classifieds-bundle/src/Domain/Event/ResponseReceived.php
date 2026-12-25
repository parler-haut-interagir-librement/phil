<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;

/**
 * A member answered the ad: the application tells its author.
 */
final readonly class ResponseReceived
{
    public function __construct(
        public ListingId $ad,
        public ResponseId $response,
        public MemberId $author,
    ) {
    }
}
