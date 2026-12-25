<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;

/**
 * The author accepted the answer: both consent, and the application puts them in touch.
 *
 * `$firstForAuthor` and `$firstForRespondent` say whether it is the first contact each makes through the ads: the
 * moment to remind them of the common frauds, with the template `_fraud.html.twig`.
 */
final readonly class ResponseAccepted
{
    public function __construct(
        public ListingId $ad,
        public ResponseId $response,
        public MemberId $author,
        public MemberId $respondent,
        public bool $firstForAuthor,
        public bool $firstForRespondent,
    ) {
    }
}
