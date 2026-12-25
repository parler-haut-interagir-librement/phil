<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use Phil\ClassifiedsBundle\Domain\DeclineReason;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;

/**
 * The answer was declined, by the author or because the ad closed: the application tells the member who sent it.
 */
final readonly class ResponseDeclined
{
    public function __construct(
        public ListingId $ad,
        public ResponseId $response,
        public MemberId $respondent,
        public DeclineReason $reason,
    ) {
    }
}
