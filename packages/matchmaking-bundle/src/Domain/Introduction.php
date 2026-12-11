<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;

/**
 * Two members who both consented to be put in touch: the partner by responding, the author by accepting. Only now
 * may the application open a conversation between them and show the partner the listing's exact place.
 */
final readonly class Introduction
{
    public function __construct(
        public ListingId $listing,
        public ResponseId $response,
        public MemberId $author,
        public MemberId $partner,
    ) {
    }
}
