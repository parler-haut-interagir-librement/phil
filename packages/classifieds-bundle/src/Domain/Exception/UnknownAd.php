<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

use Phil\Listings\ListingId;
use RuntimeException;

/**
 * No ad has the identifier, or the member may not see it: the two are not told apart.
 */
final class UnknownAd extends RuntimeException implements ClassifiedsException
{
    public static function withId(ListingId $id): self
    {
        return new self(\sprintf('No ad has the identifier "%s".', $id->value));
    }
}
