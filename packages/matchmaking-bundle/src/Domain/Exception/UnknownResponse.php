<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain\Exception;

use DomainException;
use Phil\Listings\ResponseId;

/**
 * Matchmaking keeps no record of a response under this identifier.
 */
final class UnknownResponse extends DomainException implements MatchmakingException
{
    public static function for(ResponseId $response): self
    {
        return new self(\sprintf('No response to a search for partners has the identifier "%s".', $response->value));
    }
}
