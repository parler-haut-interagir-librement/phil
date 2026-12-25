<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use DomainException;

/**
 * A new search or exchange of contacts was given the identifier of another, which stays as it was.
 */
final class IdentifierTaken extends DomainException implements MatchmakingException
{
    public static function for(string $identifier): self
    {
        return new self(\sprintf('The identifier "%s" is already taken.', $identifier));
    }
}
