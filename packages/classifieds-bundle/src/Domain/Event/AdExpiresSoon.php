<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Event;

use DateTimeImmutable;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;

/**
 * The ad expires soon and may still be extended or relaunched: the application reminds its author.
 */
final readonly class AdExpiresSoon
{
    public function __construct(
        public ListingId $ad,
        public MemberId $author,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
