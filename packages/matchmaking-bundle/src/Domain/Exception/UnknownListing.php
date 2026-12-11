<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use DomainException;
use Phil\Listings\ListingId;

/**
 * No search for partners has this identifier: none is stored, or the one stored is a listing of another kind.
 */
final class UnknownListing extends DomainException implements MatchmakingException
{
    public static function for(ListingId $listing): self
    {
        return new self(\sprintf('No search for partners has the identifier "%s".', $listing->value));
    }
}
